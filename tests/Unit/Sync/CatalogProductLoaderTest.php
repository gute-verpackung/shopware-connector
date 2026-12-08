<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Sync;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Sync\CatalogProduct;
use GuteVerpackung\SupplierConnector\Sync\CatalogProductLoader;
use GuteVerpackung\SupplierConnector\Sync\ProductNumberResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaCollection;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
use Shopware\Core\Content\Product\Aggregate\ProductPrice\ProductPriceCollection;
use Shopware\Core\Content\Product\Aggregate\ProductPrice\ProductPriceEntity;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\Price;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\PriceCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

/**
 * @internal
 */
#[CoversClass(CatalogProductLoader::class)]
final class CatalogProductLoaderTest extends TestCase
{
    private const STREAM_ID = 'stream-1';

    private const RULE_ID = 'rule-1';

    /**
     * @var list<Criteria>
     */
    private array $searches = [];

    public function testEveryPageGetsTheProductGroupFiltersAndOnlySellableProducts(): void
    {
        $fullPage = array_map(fn (int $i): ProductEntity => $this->product('P-' . $i, 1.0), range(1, 100));
        $loader = $this->loader([new ProductCollection($fullPage), new ProductCollection([$this->product('P-101', 1.0)])]);

        $products = $loader->load(self::STREAM_ID, Context::createCLIContext());

        static::assertCount(101, $products);
        static::assertCount(2, $this->searches);
        static::assertSame([0, 100], array_map(static fn (Criteria $c): ?int => $c->getOffset(), $this->searches));

        foreach ($this->searches as $criteria) {
            static::assertSame(100, $criteria->getLimit());
            $filters = $criteria->getFilters();
            static::assertCount(3, $filters, 'Gruppe, keine Vaterartikel, aktiv - auf jeder Seite genau einmal');
            static::assertInstanceOf(EqualsAnyFilter::class, $filters[0]);
            static::assertInstanceOf(MultiFilter::class, $filters[1]);
            static::assertEquals(new EqualsFilter('active', true), $filters[2]);
        }
    }

    public function testRuleTiersWinAndAProductWithoutRulePricesFallsBackToItsDefaultPrice(): void
    {
        $tiered = $this->product('A', 12.0);
        $tiered->setPrices(new ProductPriceCollection([
            $this->tier(self::RULE_ID, 10, 8.0),
            $this->tier(self::RULE_ID, 1, 10.0),
            $this->tier('other-rule', 1, 1.0),
        ]));

        $products = $this->loader([new ProductCollection([$tiered, $this->product('B', 5.0)])], ['priceSource' => 'rule', 'priceRuleId' => self::RULE_ID])
            ->load(self::STREAM_ID, Context::createCLIContext());

        static::assertSame([10 => 8.0, 1 => 10.0], $products[0]->tiers);
        static::assertSame([1 => 5.0], $products[1]->tiers);
        static::assertNotNull($this->searches[0]->getAssociations()['prices'] ?? null, 'nur die Staffeln der Regel laden');
    }

    public function testMaxPurchaseComesFromTheChosenSource(): void
    {
        $product = $this->product('A', 1.0);
        $product->setMaxPurchase(40);
        $product->setCustomFields(['custom_max' => 'max. 500 Stück']);

        $fromField = $this->loader([new ProductCollection([$product])])->load(self::STREAM_ID, Context::createCLIContext());
        $fromCustomField = $this->loader([new ProductCollection([$product])], ['maxPurchaseSource' => 'customField', 'maxPurchaseField' => 'custom_max'])
            ->load(self::STREAM_ID, Context::createCLIContext());
        $off = $this->loader([new ProductCollection([$product])], ['maxPurchaseSource' => 'off'])->load(self::STREAM_ID, Context::createCLIContext());

        static::assertSame(40, $fromField[0]->maxPurchase);
        static::assertSame('max. 500 Stück', $fromCustomField[0]->maxPurchase);
        static::assertNull($off[0]->maxPurchase);
    }

    public function testImagesStartWithTheCoverAndSkipOtherFiles(): void
    {
        $product = $this->product('A', 1.0);
        $second = $this->media('image/png', 'https://shop.example/b.png', 'hash-b');
        $cover = $this->media('image/jpeg', 'https://shop.example/a.jpg', 'hash-a', 'Karton');
        $pdf = $this->media('application/pdf', 'https://shop.example/c.pdf', 'hash-c');
        $product->setMedia(new ProductMediaCollection([$this->productMedia($second), $this->productMedia($cover), $this->productMedia($pdf)]));
        $product->setCover($this->productMedia($cover));

        $products = $this->loader([new ProductCollection([$product])], ['mediaEnabled' => true])->load(self::STREAM_ID, Context::createCLIContext());

        static::assertSame([
            ['url' => 'https://shop.example/a.jpg', 'alt' => 'Karton', 'checksum' => 'hash-a'],
            ['url' => 'https://shop.example/b.png', 'alt' => null, 'checksum' => 'hash-b'],
        ], $products[0]->images);
    }

    public function testWithoutImageSettingNoImagesAreLoaded(): void
    {
        $products = $this->loader([new ProductCollection([$this->product('A', 1.0)])])->load(self::STREAM_ID, Context::createCLIContext());

        static::assertEquals([new CatalogProduct('A', [1 => 1.0], 7, null, [])], $products);
        static::assertArrayNotHasKey('media', $this->searches[0]->getAssociations());
    }

    /**
     * @param list<ProductCollection> $pages
     * @param array<string, mixed> $config
     */
    private function loader(array $pages, array $config = []): CatalogProductLoader
    {
        $this->searches = [];
        $searches = array_map(fn (ProductCollection $page): \Closure => function (Criteria $criteria) use ($page): ProductCollection {
            $this->searches[] = $criteria;

            return $page;
        }, $pages);

        $values = [];
        foreach ($config as $key => $value) {
            $values['GvSupplierConnector.config.' . $key] = $value;
        }
        $settings = new ConnectorSettings(new StaticSystemConfigService($values));

        $streamBuilder = new class extends AbstractProductStreamBuilder {
            public function enrichCriteria(Criteria $criteria, string $id, Context $context): void
            {
                $criteria->addFilter(new EqualsAnyFilter('productNumber', ['from-' . $id]));
            }
        };

        /** @var StaticEntityRepository<ProductCollection> $repository */
        $repository = new StaticEntityRepository($searches);

        return new CatalogProductLoader($repository, $streamBuilder, new ProductNumberResolver($settings), $settings);
    }

    private function product(string $number, float $net): ProductEntity
    {
        $product = new ProductEntity();
        $product->setId(Uuid::randomHex());
        $product->setProductNumber($number);
        $product->setAvailableStock(7);
        $product->setPrice(new PriceCollection([new Price(Defaults::CURRENCY, $net, $net * 1.19, false)]));

        return $product;
    }

    private function tier(string $ruleId, int $quantityStart, float $net): ProductPriceEntity
    {
        $price = new ProductPriceEntity();
        $price->setId(Uuid::randomHex());
        $price->setRuleId($ruleId);
        $price->setQuantityStart($quantityStart);
        $price->setPrice(new PriceCollection([new Price(Defaults::CURRENCY, $net, $net * 1.19, false)]));

        return $price;
    }

    private function media(string $mimeType, string $url, string $fileHash, ?string $alt = null): MediaEntity
    {
        $media = new MediaEntity();
        $media->setId(Uuid::randomHex());
        $media->setMimeType($mimeType);
        $media->setUrl($url);
        $media->assign(['fileHash' => $fileHash]);
        $media->setTranslated(['alt' => $alt, 'title' => null]);

        return $media;
    }

    private function productMedia(MediaEntity $media): ProductMediaEntity
    {
        $productMedia = new ProductMediaEntity();
        $productMedia->setId(Uuid::randomHex());
        $productMedia->setMediaId($media->getId());
        $productMedia->setMedia($media);

        return $productMedia;
    }
}
