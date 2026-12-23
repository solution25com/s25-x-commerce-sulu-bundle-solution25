<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Widget;

use Solu1\XCommerceSulu\Settings\SettingsStore;

final class ShopKeys
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ?SettingsStore $settings = null,
    ) {
    }

    /**
     * The shop key in use: the saved one, otherwise the configured one, none after a disconnect.
     */
    public function keyFor(string $webspaceKey): ?string
    {
        if (true === $this->settings?->isDisconnected($webspaceKey)) {
            return null;
        }

        return $this->settings?->shopKey($webspaceKey) ?? $this->configuredKeyFor($webspaceKey);
    }

    public function sourceFor(string $webspaceKey): ?string
    {
        return match (true) {
            true === $this->settings?->isDisconnected($webspaceKey) => null,
            null !== $this->settings?->shopKey($webspaceKey) => 'admin',
            null !== $this->configuredKeyFor($webspaceKey) => 'config',
            default => null,
        };
    }

    public function configuredKeyFor(string $webspaceKey): ?string
    {
        $key = $this->config['webspaces'][$webspaceKey]['shop_key'] ?? $this->config['shop_key'] ?? null;

        return \is_string($key) && '' !== trim($key) ? trim($key) : null;
    }

    public function apiUrl(): string
    {
        return rtrim((string) $this->config['api_url'], '/');
    }

    public function serverApiUrl(): string
    {
        $server = $this->config['server_api_url'] ?? null;

        return \is_string($server) && '' !== trim($server) ? rtrim(trim($server), '/') : $this->apiUrl();
    }
}
