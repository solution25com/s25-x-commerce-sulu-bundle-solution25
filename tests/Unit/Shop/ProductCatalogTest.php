<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Shop;

use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Content\ContentIndex;
use Solu1\XCommerceSulu\Shop\ProductCatalog;
use Solu1\XCommerceSulu\Shop\ProductPageRepository;
use Solu1\XCommerceSulu\Shop\ProductSourceInterface;
use Solu1\XCommerceSulu\Tests\Unit\Fixtures;

final class ProductCatalogTest extends TestCase
{
    public function testSearchKeepsTheIndexOrderAndSkipsPagesThatAreNotProducts(): void
    {
        $content = $this->index([
            self::doc('cat', 'Coffee', '/coffee'),
            self::doc('p2', 'Swiss Water Decaf', '/coffee/decaf'),
            self::doc('p1', 'Ethiopia', '/coffee/ethiopia'),
        ], expectedQuery: 'decaf');
        $pages = $this->pages([
            'p1' => self::page('p1', 'Ethiopia', '14.90'),
            'p2' => self::page('p2', 'Swiss Water Decaf', '13.90'),
        ], ['cat', 'p2', 'p1']);

        $result = (new ProductCatalog($content, $pages, Fixtures::config()))->find(' decaf ', 4, 'shop', 'en');

        self::assertSame('decaf', $result['query']);
        self::assertSame(['p2', 'p1'], array_column($result['products'], 'id'));
        self::assertSame('https://shop.example/coffee/decaf', $result['products'][0]['url']);
        self::assertSame(1390, $result['products'][0]['priceCents']);
        self::assertSame('EUR', $result['products'][0]['currency']);
    }

    public function testASiteProductSourceAnswersBeforeThePages(): void
    {
        $pages = $this->createStub(ProductPageRepository::class);
        $skipping = new class implements ProductSourceInterface {
            public function find(string $query, int $limit, string $webspaceKey, string $locale): ?array
            {
                return null;
            }

            public function count(string $webspaceKey, string $locale): ?int
            {
                return null;
            }
        };
        $source = new class implements ProductSourceInterface {
            public function find(string $query, int $limit, string $webspaceKey, string $locale): ?array
            {
                return array_map(
                    static fn (int $i): array => ['id' => 'x' . $i, 'name' => $query . ' ' . $i],
                    range(1, 9),
                );
            }

            public function count(string $webspaceKey, string $locale): ?int
            {
                return 'shop' === $webspaceKey ? 9 : null;
            }
        };
        $catalog = new ProductCatalog(
            $this->createStub(ContentIndex::class),
            $pages,
            ['products' => ['templates' => []]],
            null,
            null,
            [$skipping, $source],
        );

        $result = $catalog->find(' ssl ', 3, 'shop', 'de');

        self::assertTrue($catalog->isConfigured());
        self::assertSame(['x1', 'x2', 'x3'], array_column($result['products'], 'id'));
        self::assertSame('ssl 1', $result['products'][0]['name']);
        self::assertSame(9, $catalog->count('shop', 'de'));
    }

    public function testProductsFromSourcesUnderExcludedPathsAreDropped(): void
    {
        $source = new class implements ProductSourceInterface {
            public function find(string $query, int $limit, string $webspaceKey, string $locale): ?array
            {
                return [
                    ['id' => 'open', 'url' => 'https://shop.example/de/hosting/ssl'],
                    ['id' => 'internal', 'url' => 'https://shop.example/de/internal/ssl-staff'],
                    ['id' => 'internal-root', 'url' => '/internal'],
                ];
            }

            public function count(string $webspaceKey, string $locale): ?int
            {
                return null;
            }
        };
        $config = Fixtures::config(['exclude_paths' => ['/internal']]);
        $catalog = new ProductCatalog(
            new ContentIndex(null, null, null, 'test', $config),
            $this->pages([]),
            $config,
            null,
            null,
            [$source],
        );

        self::assertSame(['open'], array_column($catalog->find('ssl', 6, 'shop', 'de')['products'], 'id'));
    }

    public function testEmptyQueryListsProductsInPageTreeOrderUpToTheLimit(): void
    {
        $content = $this->index([
            self::doc('p3', 'C', '/c'),
            self::doc('p1', 'A', '/a'),
            self::doc('p2', 'B', '/b'),
        ], expectedQuery: null);
        $pages = $this->pages([
            'p1' => self::page('p1', 'A', '1'),
            'p2' => self::page('p2', 'B', '2'),
            'p3' => self::page('p3', 'C', '3'),
        ]);

        $result = (new ProductCatalog($content, $pages, Fixtures::config()))->find('', 2, 'shop', 'en');

        self::assertSame('', $result['query']);
        self::assertSame(['p1', 'p2'], array_column($result['products'], 'id'));
    }

    public function testLimitIsBetweenOneAndSix(): void
    {
        $docs = [];
        $rows = [];
        foreach (range(1, 9) as $i) {
            $docs[] = self::doc('p' . $i, 'P' . $i, '/p' . $i);
            $rows['p' . $i] = self::page('p' . $i, 'P' . $i, '1');
        }
        $catalog = new ProductCatalog($this->index($docs), $this->pages($rows), Fixtures::config());

        self::assertCount(ProductCatalog::MAX_PRODUCTS, $catalog->find('', 50, 'shop', 'en')['products']);
        self::assertCount(1, $catalog->find('', 0, 'shop', 'en')['products']);
    }

    public function testSitesWithoutProductPagesGetAnEmptyList(): void
    {
        $catalog = new ProductCatalog(
            $this->index([self::doc('a', 'About', '/about')]),
            $this->pages([]),
            Fixtures::config()
        );
        self::assertSame(['query' => 'x', 'products' => []], $catalog->find('x', 4, 'shop', 'en'));

        $none = new ProductCatalog(
            $this->createMock(ContentIndex::class),
            $this->createMock(ProductPageRepository::class),
            Fixtures::config(['products' => ['templates' => []]])
        );
        self::assertFalse($none->isConfigured());
        self::assertSame(['query' => '', 'products' => []], $none->find('', 4, 'shop', 'en'));
        self::assertSame(0, $none->count('shop', 'en'));
    }

    public function testImageFromTheMediaManagerBecomesAnAbsoluteAddress(): void
    {
        $content = $this->index([self::doc('p1', 'A', '/a')]);
        $content->method('siteOrigin')->willReturn('https://shop.example');
        $pages = $this->pages([
            'p1' => [
                'id' => 'p1',
                'title' => 'A',
                'template' => 'product',
                'data' => ['price' => '1', 'image' => ['id' => 5]],
            ],
        ]);
        $media = new class {
            public ?array $asked = null;

            public function getById(int $id, string $locale): object
            {
                $this->asked = [$id, $locale];

                return new class {
                    public function getFormats(): array
                    {
                        return ['sulu-400x400' => '/uploads/media/sulu-400x400/05/5-cup.jpg?v=1'];
                    }
                };
            }
        };

        $catalog = new ProductCatalog($content, $pages, Fixtures::config(), $media);
        $product = $catalog->find('', 1, 'shop', 'en')['products'][0];

        self::assertSame([5, 'en'], $media->asked);
        self::assertSame('https://shop.example/uploads/media/sulu-400x400/05/5-cup.jpg?v=1', $product['imageUrl']);
    }

    /**
     * @param list<array<string, mixed>> $documents
     */
    private function index(array $documents, string|null|false $expectedQuery = false): ContentIndex
    {
        $content = $this->createMock(ContentIndex::class);
        $content->method('isAvailable')->willReturn(true);
        $documents = $content->method('documents')->willReturnCallback(function (
            string $webspace,
            string $locale,
            ?string $query,
            int $limit,
            ?string $type
        ) use (
            $documents,
            $expectedQuery
        ): array {
            self::assertSame(['shop', 'en', 'pages'], [$webspace, $locale, $type]);
            if (false !== $expectedQuery) {
                self::assertSame($expectedQuery, $query);
            }

            return $documents;
        });

        return $content;
    }

    /**
     * @param array<string, array<string, mixed>> $rows
     * @param list<string>|null $expectedIds
     */
    private function pages(array $rows, ?array $expectedIds = null): ProductPageRepository
    {
        $pages = $this->createMock(ProductPageRepository::class);
        $pages->method('isAvailable')->willReturn(true);
        $pages->method('livePages')->willReturnCallback(function (
            string $webspace,
            string $locale,
            ?array $templates,
            ?array $ids
        ) use (
            $rows,
            $expectedIds
        ): array {
            self::assertSame(['product'], $templates);
            if (null !== $expectedIds) {
                self::assertSame($expectedIds, $ids);
            }

            return array_intersect_key($rows, array_flip($ids ?? array_keys($rows)));
        });

        return $pages;
    }

    /**
     * @return array<string, mixed>
     */
    private static function doc(string $id, string $title, string $path): array
    {
        return [
            'id' => $id,
            'type' => 'pages',
            'title' => $title,
            'path' => $path,
            'url' => 'https://shop.example' . $path,
            'text' => [],
            'mediaId' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function page(string $id, string $title, string $price): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'template' => 'product',
            'data' => ['price' => $price, 'stock' => 'In stock'],
        ];
    }
}
