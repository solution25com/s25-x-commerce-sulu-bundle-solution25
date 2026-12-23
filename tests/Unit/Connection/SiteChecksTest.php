<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Connection;

use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Connection\SiteChecks;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;
use Solu1\XCommerceSulu\Widget\ShopKeys;
use Solu1\XCommerceSulu\Widget\WidgetRenderer;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SiteChecksTest extends TestCase
{
    private const KEY = 'xc_test_key_123';

    public function testContentOk(): void
    {
        $check = $this->checks(live: ['en' => 25], indexed: ['en' => 25], products: ['en' => 18])->content('shop');

        self::assertSame([
            'level' => 'ok',
            'detail' => '25 published pages, 25 in search, 18 product pages',
            'pages' => 25,
            'products' => 18,
        ], $check);
    }

    public function testContentWarnsWhenTheSearchIndexIsBehind(): void
    {
        $checks = $this->checks(
            live: ['en' => 25, 'de' => 3],
            indexed: ['en' => 20, 'de' => 3],
            products: ['en' => 0, 'de' => 0],
            locales: ['en', 'de'],
        );
        $check = $checks->content('shop');

        self::assertSame('warn', $check['level']);
        self::assertStringContainsString(
            'en: 25 published pages, 20 in search, 0 product pages · de: 3 published pages',
            $check['detail']
        );
        self::assertStringContainsString(
            'The search index has 20 of 25 pages in en, run bin/console cmsig:seal:reindex',
            $check['detail']
        );
    }

    public function testContentBadWithoutPagesOrIndex(): void
    {
        $nothing = $this->checks(live: ['en' => 0], indexed: ['en' => 0], products: ['en' => 0])->content('shop');
        self::assertSame('bad', $nothing['level']);

        $empty = $this->checks(live: ['en' => 4], indexed: ['en' => 0], products: ['en' => 0])->content('shop');
        self::assertSame('bad', $empty['level']);
        self::assertStringContainsString('The search index has no pages of this webspace', $empty['detail']);

        self::assertSame('bad', $this->checks(searchAvailable: false)->content('shop')['level']);
        self::assertSame('bad', $this->checks()->content('unknown')['level']);
    }

    public function testWebsiteOkWhenTheHomepageHasTheScriptAndTheToolsAnswer(): void
    {
        $requests = [];
        $http = new MockHttpClient(function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $method . ' ' . $url;

            return str_ends_with($url, '/shop-info')
                ? new MockResponse('{"shopName":"x"}', ['http_code' => 200])
                : new MockResponse(
                    '<html><body><script src="/bundles/xcommercesulu/widget.js" data-solu1-x-commerce data-shop-key="'
                    . self::KEY
                    . '" async></script></body></html>'
                );
        });

        $check = $this->checks(http: $http, config: ['consent' => ['required' => true]])->website('shop');

        self::assertSame([
            'level' => 'ok',
            'detail' => 'Assistant script found on shop.example · starts after cookie consent (cookie x-commerce-chat)'
                . ' · tool endpoints answer',
        ], $check);
        self::assertSame(
            ['GET https://shop.example/', 'GET https://shop.example/x-commerce/tools/shop-info'],
            $requests
        );
    }

    public function testRedirectsAreFollowedOnlyOnTheSameSite(): void
    {
        $html = '<script data-solu1-x-commerce data-shop-key="' . self::KEY . '"></script>';
        $fetched = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$fetched, $html): MockResponse {
            $fetched[] = $url;
            if (str_ends_with($url, '/shop-info')) {
                return new MockResponse('{}', ['http_code' => 200]);
            }
            if ('https://shop.example/' === $url) {
                return new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /en/']]);
            }

            return new MockResponse($html, ['http_code' => 200]);
        });
        self::assertNotSame('warn', $this->checks(http: $http)->website('shop')['level']);
        self::assertContains('https://shop.example/en/', $fetched);

        $fetched = [];
        $away = new MockHttpClient(static function (string $method, string $url) use (&$fetched): MockResponse {
            $fetched[] = $url;

            return new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['Location: https://other.example/login'],
            ]);
        });
        $result = $this->checks(http: $away)->website('shop');
        self::assertStringContainsString('redirects to another site', $result['detail']);
        self::assertNotContains('https://other.example/login', $fetched);
    }

    public function testRedirectTargets(): void
    {
        self::assertSame(
            'https://shop.example/en?view=public',
            SiteChecks::resolve('https://shop.example/en', '?view=public'),
        );
        self::assertSame('https://shop.example/a/c', SiteChecks::resolve('https://shop.example/a/b', 'c'));
        self::assertSame('https://shop.example/x', SiteChecks::resolve('https://shop.example/a/b', '/x'));
        self::assertSame('https://cdn.example/x', SiteChecks::resolve('https://shop.example/', '//cdn.example/x'));
        self::assertSame(
            'https://SHOP.example/en',
            SiteChecks::resolve('https://shop.example/', 'https://SHOP.example/en'),
        );
    }

    public function testSameSiteMeansSameSchemeHostAndPort(): void
    {
        self::assertTrue(SiteChecks::sameSite('https://SHOP.example/en', 'https://shop.example/'));
        self::assertTrue(SiteChecks::sameSite('https://shop.example:443/en', 'https://shop.example/'));
        self::assertTrue(SiteChecks::sameSite('https://shop.example/', 'http://shop.example/'));
        self::assertFalse(SiteChecks::sameSite('http://shop.example:8080/', 'https://shop.example/'));
        self::assertFalse(SiteChecks::sameSite('https://shop.example:8443/', 'https://shop.example/'));
        self::assertFalse(SiteChecks::sameSite('http://shop.example/', 'https://shop.example/'));
        self::assertFalse(SiteChecks::sameSite('https://other.example/', 'https://shop.example/'));
    }

    public function testToolsAreCheckedOnTheHttpsOriginAfterAnUpgradeRedirect(): void
    {
        $html = '<script data-solu1-x-commerce data-shop-key="' . self::KEY . '"></script>';
        $fetched = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$fetched, $html): MockResponse {
            $fetched[] = $url;
            if ('http://shop.example/' === $url) {
                return new MockResponse('', [
                    'http_code' => 301,
                    'response_headers' => ['Location: https://shop.example/'],
                ]);
            }
            if (str_starts_with($url, 'http://')) {
                return new MockResponse('', ['http_code' => 301]);
            }
            if (str_ends_with($url, '/shop-info')) {
                return new MockResponse('{}', ['http_code' => 200]);
            }

            return new MockResponse($html, ['http_code' => 200]);
        });

        $result = $this->checks(http: $http, homeUrl: 'http://shop.example/')->website('shop');
        self::assertSame('ok', $result['level'], $result['detail']);
        self::assertContains('https://shop.example/x-commerce/tools/shop-info', $fetched);
    }

    public function testACrossPortRedirectIsNotFollowed(): void
    {
        $fetched = [];
        $http = new MockHttpClient(static function (string $method, string $url) use (&$fetched): MockResponse {
            $fetched[] = $url;

            return new MockResponse('', [
                'http_code' => 302,
                'response_headers' => ['Location: http://shop.example:8080/'],
            ]);
        });

        $result = $this->checks(http: $http)->website('shop');
        self::assertStringContainsString('redirects to another site', $result['detail']);
        self::assertNotContains('http://shop.example:8080/', $fetched);
    }

    public function testACapitalisedHostIsTheSameSite(): void
    {
        $html = '<script data-solu1-x-commerce data-shop-key="' . self::KEY . '"></script>';
        $http = new MockHttpClient(static function (string $method, string $url) use ($html): MockResponse {
            if (str_ends_with($url, '/shop-info')) {
                return new MockResponse('{}', ['http_code' => 200]);
            }
            if ('https://shop.example/' === $url) {
                return new MockResponse('', [
                    'http_code' => 301,
                    'response_headers' => ['Location: https://SHOP.example/en/'],
                ]);
            }

            return new MockResponse($html, ['http_code' => 200]);
        });

        self::assertStringNotContainsString('another site', $this->checks(http: $http)->website('shop')['detail']);
    }

    public function testWebsiteWarnings(): void
    {
        $page = static fn (string $html, int $status = 200): MockHttpClient => new MockHttpClient(
            static fn (string $method, string $url): MockResponse => str_ends_with($url, '/shop-info')
                ? new MockResponse('{}', ['http_code' => 404])
                : new MockResponse($html, ['http_code' => $status])
        );

        $switchedOff = $this->checks(config: ['webspaces' => ['shop' => ['enabled' => false]]])->website('shop');
        self::assertSame('The assistant is switched off for shop.example', $switchedOff['detail']);
        self::assertSame(
            'Save the shop key to show the assistant on shop.example',
            $this->checks(config: ['shop_key' => null])->website('shop')['detail']
        );
        self::assertSame(
            'shop.example still uses the saved key, click Save to use the pasted one',
            $this->checks()->website('shop', 'xc_other_key_456')['detail']
        );
        self::assertStringStartsWith(
            'The assistant script is missing on shop.example',
            $this->checks(http: $page('<html></html>'))->website('shop')['detail']
        );
        $oldKeyPage = $page('<script data-solu1-x-commerce data-shop-key="xc_old"></script>');
        $oldKey = $this->checks(http: $oldKeyPage)->website('shop');
        self::assertSame('shop.example still shows an older shop key, clear the cache', $oldKey['detail']);
        self::assertSame(
            'shop.example answered with HTTP 503',
            $this->checks(http: $page('', 503))->website('shop')['detail']
        );

        $html = '<script data-solu1-x-commerce data-shop-key="' . self::KEY . '"></script>';
        $tools = $this->checks(http: $page($html))->website('shop');
        self::assertSame([
            'level' => 'warn',
            'detail' => 'Assistant script found on shop.example'
                . ' · The tool endpoints on shop.example answered with HTTP 404',
        ], $tools);

        $noUrl = $this->checks(homeUrl: null)->website('shop');
        self::assertSame('bad', $noUrl['level']);
    }

    /**
     * @param array<string, int> $live
     * @param array<string, int> $indexed
     * @param array<string, int> $products
     * @param array<string, mixed> $config
     * @param list<string> $locales
     */
    private function checks(
        array $live = ['en' => 1],
        array $indexed = ['en' => 1],
        array $products = ['en' => 0],
        bool $searchAvailable = true,
        ?MockHttpClient $http = null,
        array $config = [],
        array $locales = ['en'],
        ?string $homeUrl = 'https://shop.example/',
    ): SiteChecks {
        $config = Fixtures::config($config + ['shop_key' => self::KEY]);
        $webspace = Fixtures::webspace('shop', 'Bean & Brew', $locales);

        $manager = $this->createMock(WebspaceManagerInterface::class);
        $manager->method('findWebspaceByKey')->willReturnCallback(
            static fn (?string $key) => 'shop' === $key ? $webspace : null
        );
        $manager->method('findUrlByResourceLocator')->willReturn($homeUrl);

        $content = $this->createMock(ContentIndex::class);
        $content->method('isAvailable')->willReturn($searchAvailable);
        $content->method('count')->willReturnCallback(
            static fn (string $ws, string $locale, ?string $type): int => $indexed[$locale] ?? 0
        );

        $pages = $this->createMock(ProductPageRepository::class);
        $pages->method('isAvailable')->willReturn(true);
        $pages->method('countLivePages')->willReturnCallback(
            static fn (string $ws, string $locale, ?array $templates = null): int => null === $templates
                ? ($live[$locale] ?? 0)
                : ($products[$locale] ?? 0)
        );

        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/x-commerce/tools/shop-info');

        $keys = new ShopKeys($config);

        return new SiteChecks(
            $manager,
            $content,
            $pages,
            new ProductCatalog($content, $pages, $config),
            new WidgetRenderer($config, $keys, 'admin', __FILE__),
            $keys,
            'prod',
            $http ?? new MockHttpClient(new MockResponse('')),
            $urls,
        );
    }
}
