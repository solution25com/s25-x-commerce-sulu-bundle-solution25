<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Lead;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class LeadMailer
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly ?MailerInterface $mailer = null,
    ) {
    }

    public function isConfigured(string $webspaceKey): bool
    {
        return null !== $this->mailer && null !== $this->recipient($webspaceKey);
    }

    public function __invoke(LeadSubmittedEvent $event): void
    {
        $lead = $event->lead;
        $recipient = $this->recipient($lead->webspaceKey);

        if (null === $this->mailer || null === $recipient) {
            return;
        }

        $lines = [
            'Reference' => $lead->reference,
            'Site' => \sprintf('%s (%s, %s)', $lead->webspaceName, $lead->webspaceKey, $lead->locale),
            'Name' => $lead->name,
            'E-mail' => $lead->email,
            'Phone' => $lead->phone,
            'Company' => $lead->company,
            'Topic' => $lead->topic,
            'Page' => $lead->pageUrl,
            'Sent' => $lead->createdAt->format('Y-m-d H:i T'),
        ];

        $body = '';
        foreach ($lines as $label => $value) {
            if (null !== $value && '' !== $value) {
                $body .= str_pad($label . ':', 11) . $value . "\n";
            }
        }
        $body .= "\n" . $lead->message . "\n\n--\nSent by the website assistant. The visitor agreed to be contacted.\n";

        $email = (new Email())
            ->to($recipient)
            ->replyTo(new Address($lead->email, $lead->name))
            ->subject(\sprintf('[%s] Contact request from %s', $lead->webspaceName, $lead->name))
            ->text($body);

        $sender = $this->config['leads']['sender'] ?? null;
        if (\is_string($sender) && '' !== $sender) {
            $email->from($sender);
        }

        $this->mailer->send($email);
        $event->markHandled('mail');
    }

    private function recipient(string $webspaceKey): ?string
    {
        $recipient = $this->config['webspaces'][$webspaceKey]['leads']['recipient']
            ?? $this->config['leads']['recipient']
            ?? null;

        return \is_string($recipient) && '' !== $recipient ? $recipient : null;
    }
}
