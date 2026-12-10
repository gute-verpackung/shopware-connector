<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Config;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Config\MaxPurchaseSource;
use GuteVerpackung\SupplierConnector\Config\NumberSource;
use GuteVerpackung\SupplierConnector\Config\PriceSource;
use GuteVerpackung\SupplierConnector\Config\StockMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

/**
 * @internal
 */
#[CoversClass(ConnectorSettings::class)]
final class ConnectorSettingsTest extends TestCase
{
    public function testAnEmptyConfigurationFallsBackToTheDefaultsOfConfigXml(): void
    {
        $settings = new ConnectorSettings(new StaticSystemConfigService());

        static::assertSame('https://www.gute-verpackung.de', $settings->endpoint());
        static::assertNull($settings->apiKey());
        static::assertSame(NumberSource::ProductNumber, $settings->numberSource());
        static::assertSame(PriceSource::Default, $settings->priceSource());
        static::assertSame(0.0, $settings->discountPercent());
        static::assertSame(StockMode::Off, $settings->stockMode());
        static::assertSame(100, $settings->stockFlagValue());
        static::assertSame(MaxPurchaseSource::MaxPurchase, $settings->maxPurchaseSource());
        static::assertFalse($settings->mediaEnabled());
        static::assertFalse($settings->ordersEnabled());
        static::assertNull($settings->lastSync());
    }

    public function testValuesAreTrimmedAndBlankMeansUnset(): void
    {
        $settings = $this->settings([
            'endpoint' => ' http://gv-dev-http:8000/ ',
            'apiKey' => '  ',
            'orderCustomerId' => ' abc ',
        ]);

        static::assertSame('http://gv-dev-http:8000', $settings->endpoint());
        static::assertNull($settings->apiKey());
        static::assertSame('abc', $settings->orderCustomerId());
    }

    public function testSelectValuesBecomeEnumsAndUnknownValuesFallBack(): void
    {
        $settings = $this->settings([
            'numberSource' => 'customField',
            'priceSource' => 'rule',
            'stockMode' => 'flag',
            'maxPurchaseSource' => 'gibt-es-nicht',
        ]);

        static::assertSame(NumberSource::CustomField, $settings->numberSource());
        static::assertSame(PriceSource::Rule, $settings->priceSource());
        static::assertSame(StockMode::Flag, $settings->stockMode());
        static::assertSame(MaxPurchaseSource::MaxPurchase, $settings->maxPurchaseSource());
    }

    public function testInvoicesAreSentUnlessSwitchedOff(): void
    {
        static::assertTrue((new ConnectorSettings(new StaticSystemConfigService()))->invoicesEnabled());
        foreach ([false, 'false', '0', 0] as $off) {
            static::assertFalse((new ConnectorSettings(new StaticSystemConfigService(['GvSupplierConnector.config.invoicesEnabled' => $off])))->invoicesEnabled());
        }
        static::assertTrue((new ConnectorSettings(new StaticSystemConfigService(['GvSupplierConnector.config.invoicesEnabled' => true])))->invoicesEnabled());
    }

    public function testRunStatusIsStoredOutsideThePluginConfiguration(): void
    {
        $config = new StaticSystemConfigService();
        $settings = new ConnectorSettings($config);

        $settings->saveLastSync(['state' => 'ok']);
        $settings->saveLastFetch(['state' => 'failed']);

        static::assertSame(['state' => 'ok'], $config->get('GvSupplierConnector.status.lastSync'));
        static::assertSame(['state' => 'ok'], $settings->lastSync());
        static::assertSame(['state' => 'failed'], $settings->lastFetch());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function settings(array $config): ConnectorSettings
    {
        $values = [];

        foreach ($config as $key => $value) {
            $values['GvSupplierConnector.config.' . $key] = $value;
        }

        return new ConnectorSettings(new StaticSystemConfigService($values));
    }
}
