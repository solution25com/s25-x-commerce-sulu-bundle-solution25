<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

final class ToolException extends \RuntimeException
{
    public const INVALID_ARGUMENTS = 'invalid_arguments';
    public const UNKNOWN_TOOL = 'unknown_tool';
    public const UNKNOWN_SITE = 'unknown_site';
    public const NOT_FOUND = 'not_found';
    public const RATE_LIMITED = 'rate_limited';
    public const UNAVAILABLE = 'unavailable';

    private const STATUS = [
        self::INVALID_ARGUMENTS => 422,
        self::UNKNOWN_TOOL => 404,
        self::UNKNOWN_SITE => 422,
        self::NOT_FOUND => 404,
        self::RATE_LIMITED => 429,
        self::UNAVAILABLE => 503,
    ];

    /**
     * @param array<string, string> $details
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return self::STATUS[$this->reason] ?? 400;
    }

    /**
     * @return array{reason: string, message: string, details?: array<string, string>}
     */
    public function toArray(): array
    {
        return ['reason' => $this->reason, 'message' => $this->getMessage()]
            + ([] === $this->details ? [] : ['details' => $this->details]);
    }
}
