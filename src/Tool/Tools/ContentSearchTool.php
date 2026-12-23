<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool\Tools;

use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Tool\ToolContext;
use Solu1\XCommerceSulu\Tool\ToolException;
use Solu1\XCommerceSulu\Tool\ToolInterface;

final class ContentSearchTool implements ToolInterface
{
    public function __construct(private readonly ContentIndex $content)
    {
    }

    public function getName(): string
    {
        return 'content_search';
    }

    public function getTitle(): string
    {
        return 'Search the website';
    }

    public function getDescription(): string
    {
        return 'Full-text search over the published pages of this website in the current language. Returns the best '
            . 'matches with title, address and a short excerpt. Use a few precise words (product names, topics), not a '
            . 'whole sentence. Read a result with page_read before answering from it.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'minLength' => 2,
                    'maxLength' => 200,
                    'description' => 'Search words, e.g. "managed server backup".',
                ],
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 10,
                    'default' => 5,
                    'description' => 'How many results, 1 to 10.',
                ],
            ],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function call(array $arguments, ToolContext $context): array
    {
        if (!$this->content->isAvailable()) {
            throw new ToolException(ToolException::UNAVAILABLE, 'The website search is not available.');
        }

        return $this->content->search(
            $arguments['query'],
            $context->webspaceKey,
            $context->locale,
            $arguments['limit']
        );
    }
}
