<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

final class HeartbeatResult
{
    public const CONNECTED = 'connected';
    public const REJECTED = 'rejected';
    public const NOT_CONFIGURED = 'not_configured';
    public const UNREACHABLE = 'unreachable';

    public function __construct(
        public readonly string $status,
        public readonly string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $url = null,
        public readonly ?string $origin = null,
    ) {
    }

    public function isConnected(): bool
    {
        return self::CONNECTED === $this->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
            'httpStatus' => $this->httpStatus,
            'url' => $this->url,
            'origin' => $this->origin,
        ];
    }
}
