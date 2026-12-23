<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

use Psr\Cache\CacheItemPoolInterface;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Which tool endpoints the published assistant of a webspace may use.
 *
 * The answer comes from X-Commerce (the widget config of the shop's active release), not from the browser.
 * When X-Commerce cannot answer, every tool is refused as unavailable.
 */
final class Capabilities
{
    /**
     * Each tool and the assistant capabilities of which any one allows it.
     */
    public const TOOLS = [
        'products' => ['findProducts'],
        'shop_info' => ['answerQuestions'],
        'contact' => ['contactForm'],
    ];

    public const ALLOWED = 'allowed';
    public const DENIED = 'denied';
    public const UNAVAILABLE = 'unavailable';

    /**
     * X-Commerce lets shared caches reuse the config for 60 seconds, so this is no staler than the widget.
     */
    private const TTL = 60;
    private const TTL_UNAVAILABLE = 15;

    public function __construct(
        private readonly ShopKeys $shopKeys,
        private readonly XCommerceClient $client,
        private readonly ?CacheItemPoolInterface $cache = null,
        private readonly ?HttpClientInterface $http = null,
    ) {
    }

    public function allows(string $webspaceKey, string $tool): bool
    {
        return self::ALLOWED === $this->state($webspaceKey, $tool);
    }

    public function state(string $webspaceKey, string $tool): string
    {
        $published = $this->published($webspaceKey);
        if (null === $published) {
            return self::UNAVAILABLE;
        }

        foreach (self::TOOLS[$tool] ?? [] as $capability) {
            if (true === ($published[$capability] ?? false)) {
                return self::ALLOWED;
            }
        }

        return self::DENIED;
    }

    public function forget(string $webspaceKey): void
    {
        $this->cache?->deleteItem($this->cacheKey($webspaceKey, $this->shopKeys->keyFor($webspaceKey)));
    }

    /**
     * @return array<string, bool>|null null when X-Commerce did not answer with a published config
     */
    private function published(string $webspaceKey): ?array
    {
        $shopKey = $this->shopKeys->keyFor($webspaceKey);
        if (null === $shopKey || null === $this->http) {
            return null;
        }

        $item = $this->cache?->getItem($this->cacheKey($webspaceKey, $shopKey));
        if (null !== $item && $item->isHit()) {
            $cached = $item->get();

            return \is_array($cached) && \is_array($cached['capabilities'] ?? null) ? $cached['capabilities'] : null;
        }

        $capabilities = $this->fetch($shopKey, $this->client->siteOrigin($webspaceKey));
        if (null !== $item) {
            $item->set(['capabilities' => $capabilities]);
            $item->expiresAfter(null === $capabilities ? self::TTL_UNAVAILABLE : self::TTL);
            $this->cache?->save($item);
        }

        return $capabilities;
    }

    /**
     * @return array<string, bool>|null
     */
    private function fetch(string $shopKey, ?string $origin): ?array
    {
        try {
            $response = $this->http?->request(
                'GET',
                $this->shopKeys->serverApiUrl() . '/shops/' . rawurlencode($shopKey) . '/config',
                [
                    'headers' => array_filter(['Origin' => $origin, 'Accept' => 'application/json']),
                    'timeout' => 5,
                    'max_duration' => 8,
                    'max_redirects' => 0,
                ],
            );
            if (null === $response || 200 !== $response->getStatusCode()) {
                return null;
            }
            $config = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface) {
            return null;
        }

        if (!\is_array($config) || !\is_array($config['capabilities'] ?? null)) {
            return null;
        }

        $capabilities = [];
        foreach ($config['capabilities'] as $name => $on) {
            if (\is_string($name)) {
                $capabilities[$name] = true === $on;
            }
        }

        return $capabilities;
    }

    private function cacheKey(string $webspaceKey, ?string $shopKey): string
    {
        return 'solu1_x_commerce_capabilities_' . hash(
            'sha256',
            $webspaceKey . '|' . ($shopKey ?? '') . '|' . $this->shopKeys->serverApiUrl(),
        );
    }
}
