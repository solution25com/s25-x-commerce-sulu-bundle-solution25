<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Connection;

use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SiteChecks
{
    private readonly HttpClientInterface $http;

    public function __construct(
        private readonly WebspaceManagerInterface $webspaceManager,
        private readonly ContentIndex $content,
        private readonly ProductPageRepository $pages,
        private readonly ProductCatalog $products,
        private readonly WidgetRenderer $widget,
        private readonly ShopKeys $shopKeys,
        private readonly string $environment,
        ?HttpClientInterface $http = null,
        private readonly ?UrlGeneratorInterface $urls = null,
    ) {
        $this->http = $http ?? HttpClient::create();
    }

    /**
     * @return array{level: string, detail: string, pages: int, products: int}
     */
    public function content(string $webspaceKey): array
    {
        $webspace = $this->webspaceManager->findWebspaceByKey($webspaceKey);
        if (null === $webspace) {
            return ['level' => 'bad', 'detail' => 'Unknown webspace', 'pages' => 0, 'products' => 0];
        }
        if (!$this->content->isAvailable()) {
            return [
                'level' => 'bad',
                'detail' => 'Sulu\'s website search index is not available (cmsig/seal), '
                    . 'the assistant cannot read pages',
                'pages' => 0,
                'products' => 0,
            ];
        }

        $parts = [];
        $problems = [];
        $published = 0;
        $indexed = 0;
        $products = 0;
        $locales = $webspace->getAllLocalizations();
        foreach ($locales as $localization) {
            $locale = $localization->getLocale();
            try {
                $inIndex = $this->content->count($webspaceKey, $locale, 'pages');
            } catch (\Throwable $e) {
                return [
                    'level' => 'bad',
                    'detail' => 'The search index cannot be read (' . self::short($e->getMessage()) . ')',
                    'pages' => 0,
                    'products' => 0,
                ];
            }
            $live = $this->pages->countLivePages($webspaceKey, $locale);
            $productPages = $this->products->count($webspaceKey, $locale) ?? 0;

            $indexed += $inIndex;
            $published += $live ?? $inIndex;
            $products += $productPages;

            $part = [];
            if (null !== $live) {
                $part[] = self::plural($live, 'published page');
            }
            $part[] = $inIndex . ' in search';
            if ($this->products->isConfigured()) {
                $part[] = self::plural($productPages, 'product page');
            }
            $parts[] = (\count($locales) > 1 ? $locale . ': ' : '') . implode(', ', $part);

            if (null !== $live && $live > 0 && $inIndex < $live) {
                $problems[] = \sprintf(
                    'the search index has %d of %d pages in %s, run bin/console cmsig:seal:reindex',
                    $inIndex,
                    $live,
                    $locale
                );
            }
        }

        $detail = implode(' · ', $parts);
        if (0 === $published) {
            return [
                'level' => 'bad',
                'detail' => 'No published pages in this webspace',
                'pages' => 0,
                'products' => 0,
            ];
        }
        if (0 === $indexed) {
            return [
                'level' => 'bad',
                'detail' => $detail
                    . ' · The search index has no pages of this webspace, run bin/console cmsig:seal:reindex',
                'pages' => 0,
                'products' => $products,
            ];
        }

        return [
            'level' => [] === $problems ? 'ok' : 'warn',
            'detail' => $detail . ([] === $problems ? '' : ' · ' . ucfirst(implode('; ', $problems))),
            'pages' => $indexed,
            'products' => $products,
        ];
    }

    /**
     * @param string|null $testedKey
     * @return array{level: string, detail: string}
     */
    public function website(string $webspaceKey, ?string $testedKey = null): array
    {
        $webspace = $this->webspaceManager->findWebspaceByKey($webspaceKey);
        if (null === $webspace) {
            return ['level' => 'bad', 'detail' => 'Unknown webspace'];
        }

        $locale = $webspace->getDefaultLocalization()?->getLocale() ?? 'en';
        $home = $this->webspaceManager->findUrlByResourceLocator('/', $this->environment, $locale, $webspaceKey);
        $parts = \is_string($home) ? parse_url($home) : false;
        if (!\is_array($parts) || !isset($parts['host'])) {
            return [
                'level' => 'bad',
                'detail' => \sprintf('The webspace has no URL in the "%s" environment', $this->environment),
            ];
        }
        $origin = ($parts['scheme'] ?? 'https') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (!$this->widget->isEnabled($webspaceKey)) {
            return ['level' => 'warn', 'detail' => 'The assistant is switched off for ' . $host];
        }
        $key = $this->shopKeys->keyFor($webspaceKey);
        if (null === $key) {
            return ['level' => 'warn', 'detail' => 'Save the shop key to show the assistant on ' . $host];
        }
        if (null !== $testedKey && '' !== trim($testedKey) && trim($testedKey) !== $key) {
            return [
                'level' => 'warn',
                'detail' => $host . ' still uses the saved key, click Save to use the pasted one',
            ];
        }

        $page = $this->page($home, $host, $key);
        if ('ok' !== $page['level']) {
            return $page;
        }

        $consent = $this->widget->consent($webspaceKey);
        $notes = [$page['detail']];
        if ($consent['required']) {
            $notes[] = 'starts after cookie consent (cookie ' . $consent['cookie'] . ')';
        }

        if (isset($page['url'])) {
            [$scheme, $finalHost, $port] = self::origin($page['url']);
            $default = 'https' === $scheme ? 443 : 80;
            $origin = $scheme . '://' . $finalHost . ($port !== $default ? ':' . $port : '');
        }
        $tools = $this->tools($origin, $host);
        if ('ok' !== $tools['level']) {
            return ['level' => 'warn', 'detail' => implode(' · ', [...$notes, $tools['detail']])];
        }
        $notes[] = $tools['detail'];

        return ['level' => 'ok', 'detail' => implode(' · ', $notes)];
    }

    /**
     * @return array{level: string, detail: string, url?: string}
     */
    private function page(string $url, string $host, string $key): array
    {
        try {
            $redirects = 0;
            while (true) {
                $response = $this->http->request('GET', $url, [
                    'headers' => ['Accept' => 'text/html'],
                    'timeout' => 8,
                    'max_duration' => 10,
                    'max_redirects' => 0,
                ]);
                $status = $response->getStatusCode();
                $location = $status >= 300 && $status < 400
                    ? $response->getHeaders(false)['location'][0] ?? null
                    : null;
                if (null === $location || $redirects >= 3) {
                    break;
                }
                $next = self::resolve($url, $location);
                if (null === $next || !self::sameSite($next, $url)) {
                    return [
                        'level' => 'warn',
                        'detail' => \sprintf('%s redirects to another site (%s)', $host, self::short($location)),
                    ];
                }
                $url = $next;
                ++$redirects;
            }
            $html = $status < 300 ? $response->getContent(false) : '';
        } catch (\Throwable $error) {
            return [
                'level' => 'warn',
                'detail' => \sprintf(
                    'Could not load %s from the server (%s)',
                    $host,
                    self::short($error->getMessage())
                ),
            ];
        }

        if ($status >= 300) {
            return ['level' => 'warn', 'detail' => \sprintf('%s answered with HTTP %d', $host, $status)];
        }
        if (!str_contains($html, 'data-solu1-x-commerce')) {
            return [
                'level' => 'warn',
                'detail' => \sprintf(
                    'The assistant script is missing on %s, check the layout '
                    . '(auto_inject or {{ x_commerce_widget() }}) or clear the cache',
                    $host
                ),
            ];
        }
        if (!str_contains($html, 'data-shop-key="' . htmlspecialchars($key, \ENT_QUOTES) . '"')) {
            return [
                'level' => 'warn',
                'detail' => \sprintf('%s still shows an older shop key, clear the cache', $host),
            ];
        }

        return ['level' => 'ok', 'detail' => \sprintf('Assistant script found on %s', $host), 'url' => $url];
    }

    /**
     * @return array{level: string, detail: string}
     */
    private function tools(string $origin, string $host): array
    {
        try {
            $path = $this->urls?->generate('x_commerce_sulu_tools_shop_info');
        } catch (\Throwable) {
            $path = null;
        }
        if (!\is_string($path) || '' === $path) {
            return [
                'level' => 'warn',
                'detail' => 'The tool endpoints are not registered, import @XCommerceSuluBundle/config/routes.php',
            ];
        }

        try {
            $response = $this->http->request('GET', $origin . parse_url($path, \PHP_URL_PATH), [
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 8,
                'max_duration' => 10,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
        } catch (\Throwable $error) {
            return [
                'level' => 'warn',
                'detail' => \sprintf(
                    'The tool endpoints on %s could not be reached (%s)',
                    $host,
                    self::short($error->getMessage())
                ),
            ];
        }

        return 200 === $status
            ? ['level' => 'ok', 'detail' => 'tool endpoints answer']
            : [
                'level' => 'warn',
                'detail' => \sprintf('The tool endpoints on %s answered with HTTP %d', $host, $status),
            ];
    }

    private static function plural(int $n, string $one): string
    {
        return $n . ' ' . $one . (1 === $n ? '' : 's');
    }

    public static function resolve(string $base, string $location): ?string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = $parts['path'] ?? '/';
        if (str_starts_with($location, '?')) {
            return $origin . $path . $location;
        }
        if (str_starts_with($location, '#')) {
            return $origin . $path . (isset($parts['query']) ? '?' . $parts['query'] : '') . $location;
        }

        return $origin . substr($path, 0, (int) strrpos($path, '/') + 1) . $location;
    }

    public static function sameSite(string $target, string $from): bool
    {
        [$toScheme, $toHost, $toPort] = self::origin($target);
        [$fromScheme, $fromHost, $fromPort] = self::origin($from);
        if ('' === $toHost || $toHost !== $fromHost) {
            return false;
        }
        if ($toScheme === $fromScheme) {
            return $toPort === $fromPort;
        }

        return 'http' === $fromScheme && 80 === $fromPort && 'https' === $toScheme && 443 === $toPort;
    }

    /**
     * @return array{string, string, int}
     */
    private static function origin(string $url): array
    {
        $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));
        $port = parse_url($url, \PHP_URL_PORT);

        return [
            $scheme,
            strtolower((string) parse_url($url, \PHP_URL_HOST)),
            \is_int($port) ? $port : ('https' === $scheme ? 443 : 80),
        ];
    }

    private static function short(string $message): string
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        return mb_strlen($message) > 90 ? mb_substr($message, 0, 87) . '…' : $message;
    }
}
