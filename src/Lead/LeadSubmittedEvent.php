<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Lead;

final class LeadSubmittedEvent
{
    /** @var list<string> */
    private array $handledBy = [];

    public function __construct(public readonly Lead $lead)
    {
    }

    public function markHandled(string $by): void
    {
        $this->handledBy[] = $by;
    }

    public function isHandled(): bool
    {
        return [] !== $this->handledBy;
    }

    /**
     * @return list<string>
     */
    public function getHandledBy(): array
    {
        return $this->handledBy;
    }
}
