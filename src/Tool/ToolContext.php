<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

final class ToolContext
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        public readonly string $webspaceKey,
        public readonly string $webspaceName,
        public readonly string $locale,
        public readonly array $locales,
        public readonly string $caller = 'api',
    ) {
    }
}
