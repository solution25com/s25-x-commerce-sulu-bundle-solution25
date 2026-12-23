<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Settings;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

final class SettingsStore
{
    public const TABLE = 'xc_webspace_settings';

    /** @var array<string, array<string, mixed>|null> */
    private array $rows = [];

    public function __construct(
        private readonly ?Connection $connection,
        private readonly SecretBox $secretBox,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function encryptionUsable(): bool
    {
        return $this->secretBox->usable();
    }

    public function isAvailable(): bool
    {
        if (null === $this->connection) {
            return false;
        }

        try {
            $this->connection->executeQuery('SELECT 1 FROM ' . self::TABLE . ' WHERE 1 = 0');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function shopKey(string $webspaceKey): ?string
    {
        $encrypted = $this->row($webspaceKey)['shop_key_encrypted'] ?? null;
        if (!\is_string($encrypted) || '' === $encrypted) {
            return null;
        }

        $key = $this->secretBox->decrypt($encrypted, 'shop-key:' . $webspaceKey);
        if (null === $key) {
            $this->logger?->warning(
                'X-Commerce: the saved shop key of webspace "{webspace}" cannot be decrypted '
                . '(encryption key or APP_SECRET changed?); using the configuration.',
                ['webspace' => $webspaceKey]
            );
        }

        return $key;
    }

    public function pluginSecret(string $webspaceKey): ?string
    {
        $encrypted = $this->row($webspaceKey)['plugin_secret_encrypted'] ?? null;
        if (!\is_string($encrypted) || '' === $encrypted) {
            return null;
        }

        return $this->secretBox->decrypt($encrypted, 'plugin-secret:' . $webspaceKey);
    }

    public function supportsPluginSecret(): bool
    {
        if (null === $this->connection) {
            return false;
        }

        try {
            $this->connection->executeQuery('SELECT plugin_secret_encrypted FROM ' . self::TABLE . ' WHERE 1 = 0');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function widgetEnabled(string $webspaceKey): ?bool
    {
        $value = $this->row($webspaceKey)['widget_enabled'] ?? null;

        return null === $value ? null : (bool) $value;
    }

    public function consentRequired(string $webspaceKey): ?bool
    {
        $value = $this->row($webspaceKey)['consent_required'] ?? null;

        return null === $value ? null : (bool) $value;
    }

    public function consentCookie(string $webspaceKey): ?string
    {
        $value = $this->row($webspaceKey)['consent_cookie'] ?? null;

        return \is_string($value) && '' !== trim($value) ? trim($value) : null;
    }

    public function supportsDisconnect(): bool
    {
        if (null === $this->connection) {
            return false;
        }

        try {
            $this->connection->executeQuery('SELECT disconnected FROM ' . self::TABLE . ' WHERE 1 = 0');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Disconnect was clicked for this webspace and no new shop key has been saved since.
     */
    public function isDisconnected(string $webspaceKey): bool
    {
        return (bool) ($this->row($webspaceKey)['disconnected'] ?? false);
    }

    public function supportsConsent(): bool
    {
        if (null === $this->connection) {
            return false;
        }

        try {
            $this->connection->executeQuery(
                'SELECT consent_required, consent_cookie FROM ' . self::TABLE . ' WHERE 1 = 0'
            );

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>|null
     */
    public function excludePaths(string $webspaceKey): ?array
    {
        $json = $this->row($webspaceKey)['exclude_paths'] ?? null;
        if (!\is_string($json)) {
            return null;
        }

        $paths = json_decode($json, true);

        return \is_array($paths) ? array_values(array_filter($paths, 'is_string')) : null;
    }

    /**
     * @return array{updatedAt: string, updatedBy: ?string}|null
     */
    public function saved(string $webspaceKey): ?array
    {
        $row = $this->row($webspaceKey);

        return null === $row
            ? null
            : ['updatedAt' => (string) $row['updated_at'], 'updatedBy' => $row['updated_by'] ?? null];
    }

    /**
     * @param list<string> $excludePaths
     */
    public function save(
        string $webspaceKey,
        ?string $shopKey,
        bool $widgetEnabled,
        array $excludePaths,
        ?string $user,
        ?bool $consentRequired = null,
        ?string $consentCookie = null,
        ?string $pluginSecret = null,
    ): void {
        $connection = $this->connection ?? throw new \LogicException('Saving needs Doctrine.');
        $current = $this->row($webspaceKey);

        $values = [
            'webspace' => $webspaceKey,
            'shop_key_encrypted' => null !== $shopKey
                ? $this->secretBox->encrypt($shopKey, 'shop-key:' . $webspaceKey)
                : ($current['shop_key_encrypted'] ?? null),
            'shop_key_hash' => null !== $shopKey ? hash('sha256', $shopKey) : ($current['shop_key_hash'] ?? null),
            'widget_enabled' => $widgetEnabled ? 1 : 0,
            'exclude_paths' => json_encode(array_values($excludePaths), \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR),
            'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'updated_by' => $user,
        ];

        if ($this->supportsConsent()) {
            $values['consent_required'] = null !== $consentRequired
                ? ($consentRequired ? 1 : 0)
                : ($current['consent_required'] ?? null);
            $cookie = null !== $consentCookie ? trim($consentCookie) : ($current['consent_cookie'] ?? null);
            $values['consent_cookie'] = \is_string($cookie) && '' !== $cookie ? $cookie : null;
        }

        if ($this->supportsDisconnect()) {
            // A new shop key connects the webspace again; otherwise a disconnect stays in place.
            $values['disconnected'] = null !== $shopKey ? 0 : ($current['disconnected'] ?? null);
        }

        if ($this->supportsPluginSecret()) {
            $values['plugin_secret_encrypted'] = null !== $pluginSecret
                ? $this->secretBox->encrypt($pluginSecret, 'plugin-secret:' . $webspaceKey)
                : ($current['plugin_secret_encrypted'] ?? null);
        }

        $connection->transactional(static function (Connection $connection) use ($values, $webspaceKey): void {
            $connection->delete(self::TABLE, ['webspace' => $webspaceKey]);
            $connection->insert(self::TABLE, $values);
        });

        unset($this->rows[$webspaceKey]);
    }

    /**
     * The saved settings without bookkeeping, to tell whether a save changed anything.
     */
    public function fingerprint(string $webspaceKey): string
    {
        unset($this->rows[$webspaceKey]);
        $row = $this->row($webspaceKey) ?? [];
        unset($row['id'], $row['updated_at'], $row['updated_by']);
        if (isset($row['shop_key_encrypted'])) {
            $row['shop_key_encrypted'] = $row['shop_key_hash'] ?? null;
        }
        if (isset($row['plugin_secret_encrypted'])) {
            $row['plugin_secret_encrypted'] = null !== $this->pluginSecret($webspaceKey)
                ? hash('sha256', (string) $this->pluginSecret($webspaceKey))
                : 'unreadable';
        }
        ksort($row);

        return hash('sha256', json_encode($row, \JSON_THROW_ON_ERROR));
    }

    /**
     * The webspace, other than the given one, that already uses this shop key.
     */
    public function webspaceUsingKey(string $shopKey, string $exceptWebspaceKey): ?string
    {
        if (null === $this->connection) {
            return null;
        }
        $found = $this->connection->fetchOne(
            'SELECT webspace FROM ' . self::TABLE . ' WHERE shop_key_hash = ? AND webspace <> ?',
            [hash('sha256', $shopKey), $exceptWebspaceKey]
        );

        return \is_string($found) ? $found : null;
    }

    public function forgetPluginSecret(string $webspaceKey): void
    {
        if (null !== $this->connection && $this->supportsPluginSecret()) {
            $this->connection->update(self::TABLE, ['plugin_secret_encrypted' => null], ['webspace' => $webspaceKey]);
        }
        unset($this->rows[$webspaceKey]);
    }

    /**
     * Disconnects one webspace: removes its saved shop key and signing secret and marks it disconnected, so a
     * shop key from the configuration is not used either. Its other settings stay. Creates the row when the
     * webspace has none yet (a connection that comes only from the configuration).
     *
     * @return bool false when the database cannot store the disconnected state yet (migration missing)
     */
    public function disconnect(string $webspaceKey, ?string $user): bool
    {
        if (null === $this->connection || !$this->supportsDisconnect()) {
            return false;
        }

        $values = [
            'shop_key_encrypted' => null,
            'shop_key_hash' => null,
            'disconnected' => 1,
            'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'updated_by' => $user,
        ];
        if ($this->supportsPluginSecret()) {
            $values['plugin_secret_encrypted'] = null;
        }

        unset($this->rows[$webspaceKey]);
        if (null === $this->row($webspaceKey)) {
            $this->connection->insert(self::TABLE, ['webspace' => $webspaceKey] + $values);
        } else {
            $this->connection->update(self::TABLE, $values, ['webspace' => $webspaceKey]);
        }
        unset($this->rows[$webspaceKey]);

        return true;
    }

    public function reset(string $webspaceKey): void
    {
        $this->connection?->delete(self::TABLE, ['webspace' => $webspaceKey]);
        unset($this->rows[$webspaceKey]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(string $webspaceKey): ?array
    {
        if (\array_key_exists($webspaceKey, $this->rows)) {
            return $this->rows[$webspaceKey];
        }

        $row = null;
        if (null !== $this->connection) {
            try {
                $found = $this->connection->fetchAssociative(
                    'SELECT * FROM ' . self::TABLE . ' WHERE webspace = ?',
                    [$webspaceKey]
                );
                $row = false === $found ? null : $found;
            } catch (\Throwable $e) {
                $this->logger?->notice(
                    'X-Commerce: saved settings not readable ({message}); using the configuration.',
                    ['message' => $e->getMessage()]
                );
            }
        }

        return $this->rows[$webspaceKey] = $row;
    }
}
