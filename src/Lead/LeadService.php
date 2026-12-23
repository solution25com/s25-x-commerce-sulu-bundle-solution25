<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Lead;

use Psr\Cache\CacheItemPoolInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Solu1\XCommerceSulu\Tool\ToolException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface as SymfonyDispatcher;

final class LeadService
{
    private const PER_ADDRESS_PER_HOUR = 3;
    private const PER_SITE_PER_HOUR = 60;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LeadMailer $mailer,
        private readonly ?CacheItemPoolInterface $cache = null,
    ) {
    }

    public function isAvailable(string $webspaceKey): bool
    {
        if ($this->mailer->isConfigured($webspaceKey)) {
            return true;
        }

        return $this->dispatcher instanceof SymfonyDispatcher
            && \count($this->dispatcher->getListeners(LeadSubmittedEvent::class)) > 1;
    }

    /**
     * @return list<string>
     */
    public function submit(Lead $lead): array
    {
        if (!$this->isAvailable($lead->webspaceKey)) {
            throw new ToolException(
                ToolException::UNAVAILABLE,
                'Contact requests are not set up on this site yet. Please use the contact page.'
            );
        }

        $this->limit('site_' . $lead->webspaceKey, self::PER_SITE_PER_HOUR);
        $this->limit('address_' . strtolower($lead->email), self::PER_ADDRESS_PER_HOUR);

        $event = new LeadSubmittedEvent($lead);
        $this->dispatcher->dispatch($event);

        if (!$event->isHandled()) {
            throw new ToolException(
                ToolException::UNAVAILABLE,
                'The contact request could not be delivered. Please use the contact page.'
            );
        }

        return $event->getHandledBy();
    }

    private function limit(string $key, int $max): void
    {
        if (null === $this->cache) {
            return;
        }

        $item = $this->cache->getItem('x_commerce_lead_' . hash('sha256', $key . '|' . date('YmdH')));
        $count = (int) ($item->isHit() ? $item->get() : 0);

        if ($count >= $max) {
            throw new ToolException(
                ToolException::RATE_LIMITED,
                'Too many contact requests right now. Please try again in an hour or use the contact page.'
            );
        }

        $this->cache->save($item->set($count + 1)->expiresAfter(3600));
    }
}
