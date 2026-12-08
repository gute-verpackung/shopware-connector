<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Sync;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Sync\ProductNumberResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

/**
 * @internal
 */
#[CoversClass(ProductNumberResolver::class)]
final class ProductNumberResolverTest extends TestCase
{
    #[DataProvider('sources')]
    public function testBothDirectionsUseTheSameField(string $source, string $expectedNumber, string $expectedField): void
    {
        $resolver = $this->resolver($source, 'gv_number');

        static::assertSame($expectedNumber, $resolver->numberOf($this->product()));

        $filter = $resolver->filterFor(['X']);
        static::assertInstanceOf(EqualsAnyFilter::class, $filter);
        static::assertSame($expectedField, $filter->getField());
        static::assertSame(['X'], $filter->getValue());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function sources(): iterable
    {
        yield 'product number' => ['productNumber', 'SW-1', 'productNumber'];
        yield 'ean' => ['ean', '4006381333931', 'ean'];
        yield 'manufacturer number' => ['manufacturerNumber', 'M-1', 'manufacturerNumber'];
        yield 'translated custom field wins' => ['customField', 'GV-DE', 'customFields.gv_number'];
        yield 'unknown source falls back' => ['', 'SW-1', 'productNumber'];
    }

    public function testTheCustomFieldNameCannotLeaveTheSearchPath(): void
    {
        $filter = $this->resolver('customField', 'gv_number) OR 1=1; --')->filterFor(['X']);

        static::assertInstanceOf(EqualsAnyFilter::class, $filter);
        static::assertSame('customFields.gv_numberOR11', $filter->getField());
    }

    public function testBlankNumbersAreNoNumbers(): void
    {
        $product = $this->product();
        $product->setEan('   ');

        static::assertNull($this->resolver('ean')->numberOf($product));
        static::assertNull($this->resolver('customField', '')->numberOf($product));
    }

    private function product(): ProductEntity
    {
        $product = new ProductEntity();
        $product->setProductNumber('SW-1');
        $product->setEan(' 4006381333931 ');
        $product->setManufacturerNumber('M-1');
        $product->setCustomFields(['gv_number' => 'GV-DEFAULT']);
        $product->setTranslated(['customFields' => ['gv_number' => 'GV-DE']]);

        return $product;
    }

    private function resolver(string $source, string $customField = ''): ProductNumberResolver
    {
        return new ProductNumberResolver(new ConnectorSettings(new StaticSystemConfigService([
            'GvSupplierConnector.config.numberSource' => $source,
            'GvSupplierConnector.config.numberCustomField' => $customField,
        ])));
    }
}
