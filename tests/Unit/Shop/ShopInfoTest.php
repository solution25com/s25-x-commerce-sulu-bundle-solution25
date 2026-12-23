<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Shop;

use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Shop\ShopInfo;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;

final class ShopInfoTest extends TestCase
{
    private const SITE_INFO = [
        'name' => 'Bean & Brew',
        'url' => 'https://shop.example/',
        'locales' => ['en'],
        'facts' => [
            'contact_email' => 'info@example.com',
            'phone' => '+49 30 1234567',
            'opening_hours' => 'Mon–Fri 9–17',
            'address' => 'Kaffeestraße 1, Berlin',
        ],
        'contactRequests' => true,
    ];

    public function testShopInfoShapeWithInformationPages(): void
    {
        $info = $this->shopInfo(18)->build(self::SITE_INFO, 'shop', 'en');

        self::assertSame('Bean & Brew', $info['shopName']);
        self::assertSame('info@example.com', $info['email']);
        self::assertSame('+49 30 1234567', $info['phone']);
        self::assertSame('Kaffeestraße 1, Berlin', $info['address']);
        self::assertSame('Mon–Fri 9–17', $info['openingHours']);
        self::assertSame('EUR', $info['currency']);
        self::assertSame(18, $info['products']);
        self::assertTrue($info['contactRequests']);
        self::assertSame('sulu', $info['platform']);
        self::assertSame([
            [
                'title' => 'Shipping & returns',
                'url' => 'https://shop.example/shipping',
                'text' => 'Free shipping from 39 EUR, otherwise 4.90 EUR.',
            ],
            ['title' => 'FAQ', 'url' => 'https://shop.example/help/faq', 'text' => 'Indexed text.'],
        ], $info['pages']);
    }

    public function testNoCurrencyOrProductsOnSitesWithoutProductPages(): void
    {
        $info = $this->shopInfo(0)->build(['name' => 'Blog', 'facts' => []], 'shop', 'en');

        self::assertArrayNotHasKey('currency', $info);
        self::assertArrayNotHasKey('facts', $info);
        self::assertSame(0, $info['products']);
    }

    public function testConfiguredPagesOnly(): void
    {
        $info = $this->shopInfo(0, ['shop_info' => ['pages' => ['help/faq']]])->pages('shop', 'en');

        self::assertSame(['FAQ'], array_column($info, 'title'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function shopInfo(int $products, array $config = []): ShopInfo
    {
        $content = $this->createMock(ContentIndex::class);
        $content->method('isAvailable')->willReturn(true);
        $content->method('documents')->willReturn([
            [
                'id' => 'home',
                'type' => 'pages',
                'title' => 'Home',
                'path' => '/',
                'url' => 'https://shop.example/',
                'text' => ['Welcome'],
                'mediaId' => null,
            ],
            [
                'id' => 'faq',
                'type' => 'pages',
                'title' => 'FAQ',
                'path' => '/help/faq',
                'url' => 'https://shop.example/help/faq',
                'text' => ['Indexed text.'],
                'mediaId' => null,
            ],
            [
                'id' => 'p1',
                'type' => 'pages',
                'title' => 'Gift card',
                'path' => '/accessories/gift-card',
                'url' => 'https://shop.example/accessories/gift-card',
                'text' => ['Delivered by email'],
                'mediaId' => null,
            ],
            [
                'id' => 'ship',
                'type' => 'pages',
                'title' => 'Shipping & returns',
                'path' => '/shipping',
                'url' => 'https://shop.example/shipping',
                'text' => [],
                'mediaId' => null,
            ],
        ]);
        $pages = $this->createMock(ProductPageRepository::class);
        $pages->method('isAvailable')->willReturn(true);
        $pages->method('countLivePages')->willReturn($products);
        $pages->method('livePages')->willReturnCallback(
            static fn (string $ws, string $locale, ?array $templates, ?array $ids): array => null === $templates
                ? array_intersect_key([
                    'ship' => [
                        'id' => 'ship',
                        'title' => 'Shipping & returns',
                        'template' => 'default',
                        'data' => [
                            'title' => 'Shipping & returns',
                            'url' => '/shipping',
                            'article' => '<p>Free shipping from 39 EUR, otherwise 4.90 EUR.</p>',
                        ],
                    ],
                    'faq' => ['id' => 'faq', 'title' => 'FAQ', 'template' => 'default', 'data' => ['title' => 'FAQ']],
                ], array_flip($ids ?? []))
                : []
        );

        $config = Fixtures::config($config);

        return new ShopInfo($content, new ProductCatalog($content, $pages, $config), $pages, $config);
    }
}
