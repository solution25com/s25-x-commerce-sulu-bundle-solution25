<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Symfony\Component\HttpFoundation\Request;

final class SignedRequests
{
    public const SIGNATURE = 'X-XCommerce-Signature';
    private const NONCE_TTL = 600;
    private const TABLE = 'xc_plugin_nonce';

    public function __construct(
        private readonly ?SettingsStore $settings,
        private readonly ?Connection $nonces = null,
    ) {
    }

    public static function isSigned(Request $request): bool
    {
        return $request->headers->has(self::SIGNATURE);
    }

    /**
     * @return 'ok'|'not_paired'|'invalid'|'expired'|'replayed'
     */
    public function verify(Request $request, string $webspaceKey, ?int $nowMs = null): string
    {
        $secret = $this->settings?->pluginSecret($webspaceKey);
        if (null === $secret) {
            return 'not_paired';
        }

        $timestamp = (string) $request->headers->get('X-XCommerce-Timestamp', '');
        $nonce = (string) $request->headers->get('X-XCommerce-Nonce', '');
        $signature = strtolower((string) $request->headers->get(self::SIGNATURE, ''));
        if (1 !== preg_match('/^[a-f0-9]{64}$/', $signature) || 1 !== preg_match('/^[A-Za-z0-9-]{8,128}$/', $nonce)) {
            return 'invalid';
        }
        if (!PluginSignature::isFresh($timestamp, $nowMs)) {
            return 'expired';
        }

        $language = (string) $request->headers->get('Accept-Language', '');
        $customerRef = (string) $request->headers->get('X-XCommerce-Customer-Ref', '');
        $matches = false;
        foreach (self::urls($request) as $url) {
            $expected = PluginSignature::request($secret, $url, $timestamp, $nonce, $language, $customerRef);
            $matches = $matches || hash_equals($expected, $signature);
        }
        if (!$matches) {
            return 'invalid';
        }

        return $this->claimNonce($nonce, $nowMs) ? 'ok' : 'replayed';
    }

    /**
     * @return list<string>
     */
    public static function urls(Request $request): array
    {
        $host = $request->getSchemeAndHttpHost();
        $query = (string) $request->server->get('QUERY_STRING', '');
        $path = strtok($request->getRequestUri(), '?') ?: '/';
        $urls = [];
        foreach ([$host . $path . ('' !== $query ? '?' . $query : ''), $host . $request->getRequestUri()] as $url) {
            $urls[] = $url;
            $urls[] = preg_replace('#^http://#i', 'https://', $url) ?? $url;
        }

        return array_values(array_unique($urls));
    }

    private function claimNonce(string $nonce, ?int $nowMs): bool
    {
        if (null === $this->nonces) {
            return true;
        }
        $seconds = (int) floor(($nowMs ?? (int) (microtime(true) * 1000)) / 1000);
        $now = (new \DateTimeImmutable())->setTimestamp($seconds);
        try {
            $this->nonces->executeStatement(
                'DELETE FROM ' . self::TABLE . ' WHERE expires_at < ?',
                [$now->format('Y-m-d H:i:s')],
            );
            $this->nonces->insert(self::TABLE, [
                'nonce_hash' => hash('sha256', $nonce),
                'expires_at' => $now->modify('+' . self::NONCE_TTL . ' seconds')->format('Y-m-d H:i:s'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
