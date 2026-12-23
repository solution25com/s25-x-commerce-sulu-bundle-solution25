<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

final class PluginSignature
{
    public const CONNECT_PATH = '/api/plugin/v1/connect';
    public const MAX_AGE_MS = 300_000;

    public static function connect(string $secret, string $timestamp, string $shopKey, string $toolsUrl): string
    {
        return self::sign($secret, ['POST', self::CONNECT_PATH, $timestamp, $shopKey, $toolsUrl]);
    }

    public static function request(
        string $secret,
        string $url,
        string $timestamp,
        string $nonce,
        string $language,
        string $customerRef,
    ): string {
        return self::sign($secret, ['GET', $url, $timestamp, $nonce, $language, $customerRef]);
    }

    public static function isFresh(string $timestamp, ?int $nowMs = null): bool
    {
        if (preg_match('/^\d{13}$/', $timestamp) !== 1) {
            return false;
        }
        $nowMs ??= (int) floor(microtime(true) * 1000);

        return abs($nowMs - (int) $timestamp) <= self::MAX_AGE_MS;
    }

    public static function isSecret(string $secret): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{32,128}$/', $secret) === 1;
    }

    /**
     * @param list<string> $parts
     */
    private static function sign(string $secret, array $parts): string
    {
        return hash_hmac('sha256', implode("\n", $parts), $secret);
    }
}
