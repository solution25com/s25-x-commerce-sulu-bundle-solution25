<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\EventListener;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Solu1\XCommerceSulu\Connection\XCommerceClient;
use Solu1\XCommerceSulu\Settings\SettingsStore;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

final class AutoHeartbeatListener
{
    public const INTERVAL = 1800;

    private const TIMEOUT = 2.0;

    public function __construct(
        private readonly WidgetRenderer $renderer,
        private readonly ShopKeys $shopKeys,
        private readonly XCommerceClient $client,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?SettingsStore $settings = null,
    ) {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        if (null === $this->cache || !$event->isMainRequest() || !$this->renderer->supports($request)) {
            return;
        }
        $webspace = $this->renderer->webspaceKey($request);
        $key = null !== $webspace ? $this->shopKeys->keyFor($webspace) : null;
        if (null === $webspace || null === $key) {
            return;
        }

        try {
            $item = $this->cache->getItem('x_commerce_heartbeat_' . hash('sha256', $webspace . "\n" . $key));
            if ($item->isHit()) {
                return;
            }
            if (!$this->cache->save($item->set(time())->expiresAfter(self::INTERVAL))) {
                return;
            }

            $secret = $this->settings?->pluginSecret($webspace);
            if (null !== $secret) {
                $connect = $this->client->connect($webspace, $secret, null, null, self::TIMEOUT);
                $connected = 'connected' === $connect['status'];
                $message = $connect['message'];
            } else {
                $result = $this->client->heartbeat($webspace, $request->getSchemeAndHttpHost(), null, self::TIMEOUT);
                $connected = $result->isConnected();
                $message = $result->message;
            }
            if (!$connected) {
                $this->logger?->warning('X-Commerce heartbeat: {message}', [
                    'message' => $message,
                    'webspace' => $webspace,
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger?->warning('X-Commerce heartbeat failed: {message}', ['message' => $e->getMessage()]);
        }
    }
}
