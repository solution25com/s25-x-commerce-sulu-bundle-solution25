<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class XCommerceClient
{
    private const DEVELOPMENT = ['dev', 'test'];

    private readonly ?HttpClientInterface $http;

    public function __construct(
        private readonly ShopKeys $shopKeys,
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly string $environment,
        ?HttpClientInterface $http = null,
        private readonly ?UrlGeneratorInterface $urls = null,
    ) {
        $this->http = self::guarded($http, $environment);
    }

    /**
     * Outside development X-Commerce is a public HTTPS service, so private network addresses are refused.
     */
    public static function guarded(?HttpClientInterface $http, string $environment): ?HttpClientInterface
    {
        return null === $http || \in_array($environment, self::DEVELOPMENT, true)
            ? $http
            : new NoPrivateNetworkHttpClient($http);
    }

    /**
     * The transport error without addresses: they contain the shop key.
     */
    public static function reason(\Throwable $error): string
    {
        $message = preg_replace('#[a-z][a-z0-9+.-]*://\S+#i', '[address]', $error->getMessage()) ?? '';
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? '');

        return mb_substr('' !== $message ? $message : $error::class, 0, 200);
    }

    /**
     * @param string|null $siteUrl
     * @param string|null $shopKey
     * @param float $timeout
     */
    public function heartbeat(
        string $webspaceKey,
        ?string $siteUrl = null,
        ?string $shopKey = null,
        float $timeout = 10.0,
    ): HeartbeatResult {
        $key = null !== $shopKey && '' !== trim($shopKey) ? trim($shopKey) : $this->shopKeys->keyFor($webspaceKey);
        if (null === $key || null === $this->http) {
            return new HeartbeatResult(HeartbeatResult::NOT_CONFIGURED, 'No shop key is configured for this site.');
        }

        $origin = null !== $siteUrl ? $this->origin($siteUrl) : $this->siteOrigin($webspaceKey);
        $url = $this->shopKeys->serverApiUrl() . '/shops/' . rawurlencode($key) . '/heartbeat';

        try {
            $response = $this->http->request('GET', $url, [
                'headers' => array_filter(['Origin' => $origin, 'Accept' => 'application/json']),
                'timeout' => $timeout,
                'max_duration' => $timeout,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            return new HeartbeatResult(
                HeartbeatResult::UNREACHABLE,
                'X-Commerce could not be reached: ' . self::reason($e),
                null,
                $url,
                $origin
            );
        }

        return match (true) {
            204 === $status, 200 === $status => new HeartbeatResult(
                HeartbeatResult::CONNECTED,
                'Connected: X-Commerce accepted the shop key and this domain.',
                $status,
                $url,
                $origin
            ),
            403 === $status => new HeartbeatResult(
                HeartbeatResult::REJECTED,
                'X-Commerce did not accept the shop key, or this domain is not one of the shop\'s allowed domains.',
                $status,
                $url,
                $origin
            ),
            default => new HeartbeatResult(
                HeartbeatResult::UNREACHABLE,
                \sprintf('X-Commerce answered with HTTP %d.', $status),
                $status,
                $url,
                $origin
            ),
        };
    }

    /**
     * @return array{status: string, message: string, httpStatus: ?int, toolsUrl: ?string}
     */
    public function connect(
        string $webspaceKey,
        ?string $secret,
        ?string $shopKey = null,
        ?int $nowMs = null,
        float $timeout = 10.0,
    ): array {
        $key = null !== $shopKey && '' !== trim($shopKey) ? trim($shopKey) : $this->shopKeys->keyFor($webspaceKey);
        $toolsUrl = $this->toolsUrl($webspaceKey);
        $result = static fn (string $status, string $message, ?int $http = null): array => [
            'status' => $status,
            'message' => $message,
            'httpStatus' => $http,
            'toolsUrl' => $toolsUrl,
        ];
        if (null === $key || null === $secret || '' === $secret || null === $this->http) {
            return $result('not_configured', 'Paste the signing secret from X-Commerce to let it call this site.');
        }
        if (null === $toolsUrl || !str_starts_with($toolsUrl, 'https://')) {
            return $result('invalid_url', 'X-Commerce calls sites only over HTTPS; this webspace has no HTTPS URL.');
        }

        $timestamp = (string) ($nowMs ?? (int) floor(microtime(true) * 1000));
        try {
            $response = $this->http->request('POST', $this->connectUrl(), [
                'headers' => [
                    'Accept' => 'application/json',
                    'X-XCommerce-Timestamp' => $timestamp,
                    'X-XCommerce-Signature' => PluginSignature::connect($secret, $timestamp, $key, $toolsUrl),
                ],
                'json' => ['shopKey' => $key, 'toolsUrl' => $toolsUrl],
                'timeout' => $timeout,
                'max_duration' => $timeout,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            return $result('unreachable', 'X-Commerce could not be reached: ' . self::reason($e));
        }

        return match (true) {
            204 === $status, 200 === $status => $result(
                'connected',
                'X-Commerce accepted the signing secret and calls this site at ' . $toolsUrl . '.',
                $status,
            ),
            401 === $status => $result(
                'rejected',
                'X-Commerce did not accept the signing secret. Create a new one in X-Commerce and paste it here.',
                $status,
            ),
            400 === $status => $result(
                'invalid_url',
                'X-Commerce did not accept ' . $toolsUrl . '. The domain must be one of the shop\'s allowed domains.',
                $status,
            ),
            default => $result('unreachable', \sprintf('X-Commerce answered with HTTP %d.', $status), $status),
        };
    }

    public function connectUrl(): string
    {
        $api = $this->shopKeys->serverApiUrl();
        if (1 === preg_match('#^(.*)/chat/v1$#', $api, $match)) {
            return $match[1] . '/plugin/v1/connect';
        }

        return ($this->origin($api) ?? $api) . PluginSignature::CONNECT_PATH;
    }

    /**
     * The tool endpoints' address that X-Commerce calls: the site's origin plus the route path, which includes the
     * installation's base path (e.g. https://shop.example/app/x-commerce/tools for a site served under /app).
     */
    public function toolsUrl(string $webspaceKey): ?string
    {
        $origin = $this->siteOrigin($webspaceKey);
        if (null === $origin) {
            return null;
        }

        $path = '/x-commerce/tools/products';
        try {
            $path = $this->urls?->generate(WidgetRenderer::TOOLS_ROUTE) ?? $path;
        } catch (\Throwable) {
        }
        $path = (string) parse_url($path, \PHP_URL_PATH);

        return $origin . (preg_replace('#/products$#', '', $path) ?? '/x-commerce/tools');
    }

    public function siteOrigin(string $webspaceKey): ?string
    {
        $home = $this->webspaceManager->findUrlByResourceLocator(
            '/',
            $this->environment,
            $this->defaultLocale($webspaceKey),
            $webspaceKey
        );

        return $this->origin($home);
    }

    private function origin(?string $url): ?string
    {
        $parts = \is_string($url) ? parse_url($url) : false;
        if (!\is_array($parts) || !isset($parts['host'])) {
            return null;
        }

        return ($parts['scheme'] ?? 'https') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private function defaultLocale(string $webspaceKey): string
    {
        return $this->webspaceManager->findWebspaceByKey($webspaceKey)?->getDefaultLocalization()?->getLocale() ?? 'en';
    }
}
