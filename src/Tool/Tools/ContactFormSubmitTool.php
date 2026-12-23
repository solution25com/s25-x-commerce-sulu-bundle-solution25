<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tool\Tools;

use Solu1\XCommerceSulu\Lead\Lead;
use Solu1\XCommerceSulu\Lead\LeadService;
use Solu1\XCommerceSulu\Tool\ToolContext;
use Solu1\XCommerceSulu\Tool\ToolInterface;

final class ContactFormSubmitTool implements ToolInterface
{
    public function __construct(private readonly LeadService $leads)
    {
    }

    public function getName(): string
    {
        return 'contact_form_submit';
    }

    public function getTitle(): string
    {
        return 'Send a contact request';
    }

    public function getDescription(): string
    {
        return 'Sends the visitor\'s contact request to the site owner. '
            . 'Only call it after the visitor gave their name, '
            . 'e-mail address and message, saw a summary of what will be sent, and explicitly agreed to be contacted '
            . '(consent: true). Never invent or guess any of these values. Returns a reference to give to the visitor.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'minLength' => 1,
                    'maxLength' => 120,
                    'description' => 'Full name as the visitor wrote it.',
                ],
                'email' => [
                    'type' => 'string',
                    'format' => 'email',
                    'maxLength' => 254,
                    'description' => 'E-mail address for the reply.',
                ],
                'message' => [
                    'type' => 'string',
                    'minLength' => 1,
                    'maxLength' => 3000,
                    'description' => 'What the visitor wants, in their words.',
                ],
                'consent' => [
                    'type' => 'boolean',
                    'const' => true,
                    'description' => 'True only when the visitor explicitly agreed to be contacted.',
                ],
                'phone' => ['type' => 'string', 'maxLength' => 40],
                'company' => ['type' => 'string', 'maxLength' => 120],
                'topic' => [
                    'type' => 'string',
                    'maxLength' => 120,
                    'description' => 'Short subject, e.g. the product asked about.',
                ],
                'page_url' => [
                    'type' => 'string',
                    'maxLength' => 500,
                    'description' => 'Address of the page the visitor was on.',
                ],
            ],
            'required' => ['name', 'email', 'message', 'consent'],
            'additionalProperties' => false,
        ];
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function call(array $arguments, ToolContext $context): array
    {
        $lead = new Lead(
            reference: 'XC-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
            webspaceKey: $context->webspaceKey,
            webspaceName: $context->webspaceName,
            locale: $context->locale,
            name: $arguments['name'],
            email: $arguments['email'],
            message: $arguments['message'],
            phone: ($arguments['phone'] ?? '') ?: null,
            company: ($arguments['company'] ?? '') ?: null,
            topic: ($arguments['topic'] ?? '') ?: null,
            pageUrl: ($arguments['page_url'] ?? '') ?: null,
            source: 'assistant:' . $context->caller,
        );

        $deliveredBy = $this->leads->submit($lead);

        return ['sent' => true, 'reference' => $lead->reference, 'deliveredBy' => $deliveredBy];
    }
}
