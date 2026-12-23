<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

interface ToolInterface
{
    public const TAG = 'x_commerce_sulu.tool';

    public function getName(): string;

    public function getTitle(): string;

    public function getDescription(): string;

    /**
     * @return array<string, mixed>
     */
    public function getInputSchema(): array;

    public function isReadOnly(): bool;

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function call(array $arguments, ToolContext $context): array;
}
