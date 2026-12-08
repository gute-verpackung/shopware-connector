<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Sync;

use GuteVerpackung\SupplierConnector\Config\StockMode;
use GuteVerpackung\SupplierConnector\Sync\CatalogProduct;
use GuteVerpackung\SupplierConnector\Sync\CatalogRowBuilder;
use GuteVerpackung\SupplierConnector\Sync\CatalogRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(CatalogRowBuilder::class)]
#[CoversClass(CatalogRows::class)]
final class CatalogRowBuilderTest extends TestCase
{
    public function testDiscountIsAppliedToEveryTierInQuantityOrder(): void
    {
        $rows = $this->build([new CatalogProduct('A', [10 => 9.0, 1 => 10.0], 5)], discount: 10.0);

        static::assertSame([
            ['number' => 'A', 'quantity' => 1, 'price' => 9.0],
            ['number' => 'A', 'quantity' => 10, 'price' => 8.1],
        ], $rows->prices);
        static::assertSame([], $rows->stock);
    }

    public function testDiscountIsClampedToZeroToHundred(): void
    {
        static::assertSame(0.0, $this->build([new CatalogProduct('A', [1 => 10.0], 0)], discount: 150.0)->prices[0]['price']);
        static::assertSame(10.0, $this->build([new CatalogProduct('A', [1 => 10.0], 0)], discount: -5.0)->prices[0]['price']);
    }

    public function testAvailableModeReportsTheRealQuantityButNeverBelowZero(): void
    {
        $rows = $this->build([
            new CatalogProduct('A', [1 => 1.0], 7),
            new CatalogProduct('B', [1 => 1.0], -2),
        ], StockMode::Available);

        static::assertSame([
            ['number' => 'A', 'stock' => 7, 'maxPurchase' => null],
            ['number' => 'B', 'stock' => 0, 'maxPurchase' => null],
        ], $rows->stock);
    }

    public function testFlagModeHidesTheRealQuantity(): void
    {
        $rows = $this->build([
            new CatalogProduct('A', [1 => 1.0], 3),
            new CatalogProduct('B', [1 => 1.0], 0),
            new CatalogProduct('C', [1 => 1.0], -4),
        ], StockMode::Flag);

        static::assertSame([
            ['number' => 'A', 'stock' => 100, 'maxPurchase' => null],
            ['number' => 'B', 'stock' => 0, 'maxPurchase' => null],
            ['number' => 'C', 'stock' => 0, 'maxPurchase' => null],
        ], $rows->stock);
    }

    public function testDuplicateAndMissingNumbersAreReportedNotSent(): void
    {
        $rows = $this->build([
            new CatalogProduct('A', [1 => 1.0], 1),
            new CatalogProduct('A', [1 => 2.0], 1),
            new CatalogProduct(null, [1 => 3.0], 1),
        ], StockMode::Available);

        static::assertSame([['number' => 'A', 'quantity' => 1, 'price' => 1.0]], $rows->prices);
        static::assertCount(1, $rows->stock);
        static::assertCount(1, $rows->media);
        static::assertCount(2, $rows->skipped);
    }

    public function testAProductWithoutPriceStillReportsStockAndIsNotCounted(): void
    {
        $rows = $this->build([new CatalogProduct('A', [], 4), new CatalogProduct('B', [1 => 1.0], 4)], StockMode::Available);

        static::assertSame(['"A" hat keinen Preis'], $rows->skipped);
        static::assertCount(2, $rows->stock);
        static::assertSame(1, $rows->productCount());
    }

    public function testMaxPurchaseTravelsWithTheStock(): void
    {
        $rows = $this->build([
            new CatalogProduct('A', [1 => 1.0], 3, 500),
            new CatalogProduct('B', [1 => 1.0], 3, 0),
        ], StockMode::Available);

        static::assertSame(500, $rows->stock[0]['maxPurchase']);
        static::assertNull($rows->stock[1]['maxPurchase'], '0 ist keine Grenze, sondern nicht gepflegt');
    }

    public function testMediaRowsKeepAtMostTenImagesPerNumber(): void
    {
        $images = array_map(static fn (int $i): array => ['url' => 'https://shop.example/' . $i . '.jpg', 'alt' => null, 'checksum' => (string) $i], range(1, 12));

        $rows = $this->build([new CatalogProduct('A', [1 => 1.0], 0, null, $images), new CatalogProduct('B', [1 => 1.0], 0)]);

        static::assertCount(10, $rows->media[0]['images']);
        static::assertSame('1', $rows->media[0]['images'][0]['checksum']);
        static::assertSame(['number' => 'B', 'images' => []], $rows->media[1]);
    }

    #[DataProvider('quantities')]
    public function testMaxPurchaseIsReadFromWhatPeopleType(mixed $value, ?int $expected): void
    {
        static::assertSame($expected, CatalogRowBuilder::quantity($value));
    }

    /**
     * @return iterable<string, array{mixed, ?int}>
     */
    public static function quantities(): iterable
    {
        yield 'int' => [500, 500];
        yield 'numeric string' => ['500', 500];
        yield 'thousands separator' => ['1.000', 1000];
        yield 'text around the number' => ['max. 500 Stück', 500];
        yield 'float' => [250.0, 250];
        yield 'zero means no limit' => [0, null];
        yield 'no number' => ['unbegrenzt', null];
        yield 'empty' => ['', null];
        yield 'bool' => [true, null];
        yield 'null' => [null, null];
    }

    /**
     * @param list<CatalogProduct> $products
     */
    private function build(array $products, StockMode $stockMode = StockMode::Off, float $discount = 0.0): CatalogRows
    {
        return (new CatalogRowBuilder())->build($products, $discount, $stockMode, 100);
    }
}
