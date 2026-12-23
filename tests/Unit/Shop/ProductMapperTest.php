<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Tests\Unit\Shop;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solu1\XCommerceSulu\Shop\ProductMapper;

final class ProductMapperTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, ?int}>
     */
    public static function prices(): iterable
    {
        yield 'dot decimals' => ['14.90', 1490];
        yield 'comma decimals' => ['14,90', 1490];
        yield 'one decimal' => ['14,9', 1490];
        yield 'whole number' => ['129', 12900];
        yield 'euro sign and space' => ['14,90 €', 1490];
        yield 'currency code first' => ['EUR 13.50', 1350];
        yield 'German thousands' => ['1.234,50', 123450];
        yield 'English thousands' => ['1,234.50', 123450];
        yield 'thousands only' => ['1.500', 150000];
        yield 'from price' => ['ab 9,99 €', 999];
        yield 'leading dot' => ['.99', 99];
        yield 'leading comma' => [',99 €', 99];
        yield 'zero point' => ['0.99', 99];
        yield 'negative leading dot' => ['-.99', null];
        yield 'negative leading comma' => ['-,99 €', null];
        yield 'negative zero point' => ['-0.99', null];
        yield 'float' => [12.9, 1290];
        yield 'int' => [25, 2500];
        yield 'empty' => ['', null];
        yield 'text' => ['on request', null];
        yield 'negative' => ['-5.00', null];
        yield 'null' => [null, null];
        yield 'array' => [['14.90'], null];
    }

    #[DataProvider('prices')]
    public function testPriceCents(mixed $price, ?int $cents): void
    {
        self::assertSame($cents, ProductMapper::priceCents($price));
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function stocks(): iterable
    {
        yield 'in stock' => ['In stock', true];
        yield 'few left' => ['Only a few left', true];
        yield 'out of stock' => ['Out of stock', false];
        yield 'sold out' => ['Sold out', false];
        yield 'German sold out' => ['Ausverkauft', false];
        yield 'German not deliverable' => ['Derzeit nicht lieferbar', false];
        yield 'German available' => ['Sofort lieferbar', true];
        yield 'number' => ['12', true];
        yield 'zero' => ['0', false];
        yield 'no text' => [null, true];
    }

    #[DataProvider('stocks')]
    public function testAvailable(?string $stock, bool $available): void
    {
        self::assertSame($available, ProductMapper::available($stock));
    }

    public function testMapsAProductPageLikeShopware(): void
    {
        $product = (new ProductMapper('EUR'))->map('uuid-1', 'Swiss Water Decaf', [
            'price' => '13.90',
            'sku' => 'BB-1004',
            'stock' => 'Only a few left',
            'teaser' => '',
            'description' => '<p>Decaffeinated&nbsp;without <strong>chemicals</strong>.</p>',
            'image' => ['id' => 7],
        ], 'https://shop.example/coffee/swiss-water-decaf', 'https://shop.example/media/7.jpg');

        self::assertSame([
            'id' => 'uuid-1',
            'name' => 'Swiss Water Decaf',
            'priceCents' => 1390,
            'currency' => 'EUR',
            'url' => 'https://shop.example/coffee/swiss-water-decaf',
            'imageUrl' => 'https://shop.example/media/7.jpg',
            'available' => true,
            'stock' => 'Only a few left',
            'productNumber' => 'BB-1004',
            'description' => 'Decaffeinated without chemicals.',
        ], $product);
    }

    public function testLeavesOutWhatThePageDoesNotHave(): void
    {
        $product = (new ProductMapper())->map('uuid-2', 'Gift Card', ['stock' => 'Out of stock'], null);

        self::assertSame(
            ['id' => 'uuid-2', 'name' => 'Gift Card', 'available' => false, 'stock' => 'Out of stock'],
            $product
        );
    }

    public function testNumericStockIsANumberAndPropertyNamesAreConfigurable(): void
    {
        $mapper = new ProductMapper('CHF', [
            'price' => 'preis',
            'sku' => 'artikelnummer',
            'stock' => 'bestand',
            'description' => ['kurztext'],
            'image' => 'bild',
        ]);
        $product = $mapper->map('u', 'Kaffee', [
            'preis' => '9.50',
            'artikelnummer' => 'K-1',
            'bestand' => '12',
            'kurztext' => str_repeat('a', 400),
            'bild' => [['id' => 3]],
        ], '/kaffee');

        self::assertSame(950, $product['priceCents']);
        self::assertSame('CHF', $product['currency']);
        self::assertSame(12, $product['stock']);
        self::assertSame('K-1', $product['productNumber']);
        self::assertSame(ProductMapper::DESCRIPTION_LENGTH, mb_strlen($product['description']));
        self::assertSame(3, $mapper->imageId(['bild' => [['id' => 3]]]));
        self::assertSame(5, $mapper->imageId(['bild' => ['ids' => [5], 'displayOption' => 'left']]));
        self::assertNull($mapper->imageId(['bild' => ['ids' => []]]));
        self::assertNull($mapper->imageId(['bild' => null]));
    }
}
