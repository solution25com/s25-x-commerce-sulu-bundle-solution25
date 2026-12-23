<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Lead;

final class Lead
{
    public function __construct(
        public readonly string $reference,
        public readonly string $webspaceKey,
        public readonly string $webspaceName,
        public readonly string $locale,
        public readonly string $name,
        public readonly string $email,
        public readonly string $message,
        public readonly ?string $phone = null,
        public readonly ?string $company = null,
        public readonly ?string $topic = null,
        public readonly ?string $pageUrl = null,
        public readonly string $source = 'assistant',
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable(),
    ) {
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'webspace' => $this->webspaceKey,
            'locale' => $this->locale,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'company' => $this->company,
            'topic' => $this->topic,
            'message' => $this->message,
            'pageUrl' => $this->pageUrl,
            'source' => $this->source,
            'createdAt' => $this->createdAt->format(\DATE_ATOM),
        ];
    }
}
