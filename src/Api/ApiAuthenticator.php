<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Api;

use Symfony\Component\HttpFoundation\Request;

final class ApiAuthenticator
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config)
    {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->token();
    }

    public function isAuthenticated(Request $request): bool
    {
        $token = $this->token();
        $header = (string) $request->headers->get('Authorization', '');

        if ('' === $token || !preg_match('/^Bearer\s+(\S+)$/i', $header, $match)) {
            return false;
        }

        return hash_equals(hash('sha256', $token), hash('sha256', $match[1]));
    }

    private function token(): string
    {
        $token = $this->config['api']['token'] ?? null;

        return \is_string($token) ? trim($token) : '';
    }
}
