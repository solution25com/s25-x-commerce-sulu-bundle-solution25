<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool;

final class ToolRegistry
{
    /** @var array<string, ToolInterface> */
    private array $tools = [];

    /**
     * @param iterable<ToolInterface> $tools
     * @param list<string> $disabled
     */
    public function __construct(
        iterable $tools,
        private readonly ArgumentValidator $validator,
        array $disabled = [],
    ) {
        foreach ($tools as $tool) {
            if (!\in_array($tool->getName(), $disabled, true)) {
                $this->tools[$tool->getName()] = $tool;
            }
        }

        ksort($this->tools);
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * @return list<array{
     * name: string,
     * title: string,
     * description: string,
     * inputSchema: array<string, mixed>,
     * annotations: array<string, bool|string>
     * }>
     */
    public function describe(): array
    {
        return array_values(array_map(static fn (ToolInterface $tool): array => [
            'name' => $tool->getName(),
            'title' => $tool->getTitle(),
            'description' => $tool->getDescription(),
            'inputSchema' => $tool->getInputSchema(),
            'annotations' => [
                'title' => $tool->getTitle(),
                'readOnlyHint' => $tool->isReadOnly(),
                'destructiveHint' => false,
                'openWorldHint' => !$tool->isReadOnly(),
            ],
        ], $this->tools));
    }

    /**
     * @return array<string, mixed>
     */
    public function call(string $name, mixed $arguments, ToolContext $context): array
    {
        $tool = $this->tools[$name] ?? throw new ToolException(
            ToolException::UNKNOWN_TOOL,
            \sprintf('There is no tool "%s" on this site.', $name)
        );

        return $tool->call($this->validator->validate($arguments, $tool->getInputSchema()), $context);
    }
}
