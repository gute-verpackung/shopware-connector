<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Config;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Typisierter Zugriff auf die Plugin-Konfiguration: Vorgaben und
 * Plausibilitaet an einer Stelle statt ueberall getString().
 *
 * Unbekannte Werte in Auswahlfeldern fallen auf dieselbe Vorgabe zurueck
 * wie ein leeres Feld.
 */
final readonly class ConnectorSettings
{
    private const CONFIG_PREFIX = 'GvSupplierConnector.config.';

    /**
     * Stand der letzten Laeufe fuer den Admin, genau ein Wert je Shop.
     */
    private const STATUS_PREFIX = 'GvSupplierConnector.status.';

    private const DEFAULT_ENDPOINT = 'https://www.gute-verpackung.de';

    private const DEFAULT_STOCK_FLAG_VALUE = 100;

    public function __construct(
        private SystemConfigService $systemConfig,
    ) {
    }

    public function endpoint(): string
    {
        return rtrim($this->string('endpoint') ?? self::DEFAULT_ENDPOINT, '/');
    }

    public function apiKey(): ?string
    {
        return $this->string('apiKey');
    }

    public function productStreamId(): ?string
    {
        return $this->string('productStreamId');
    }

    public function numberSource(): NumberSource
    {
        return NumberSource::tryFrom($this->string('numberSource') ?? '') ?? NumberSource::ProductNumber;
    }

    public function numberCustomField(): ?string
    {
        return $this->string('numberCustomField');
    }

    public function priceSource(): PriceSource
    {
        return PriceSource::tryFrom($this->string('priceSource') ?? '') ?? PriceSource::Default;
    }

    public function priceRuleId(): ?string
    {
        return $this->string('priceRuleId');
    }

    public function discountPercent(): float
    {
        return (float) ($this->systemConfig->get(self::CONFIG_PREFIX . 'discountPercent') ?? 0.0);
    }

    public function stockMode(): StockMode
    {
        return StockMode::tryFrom($this->string('stockMode') ?? '') ?? StockMode::Off;
    }

    public function stockFlagValue(): int
    {
        return (int) ($this->systemConfig->get(self::CONFIG_PREFIX . 'stockFlagValue') ?? self::DEFAULT_STOCK_FLAG_VALUE);
    }

    public function maxPurchaseSource(): MaxPurchaseSource
    {
        return MaxPurchaseSource::tryFrom($this->string('maxPurchaseSource') ?? '') ?? MaxPurchaseSource::MaxPurchase;
    }

    public function maxPurchaseField(): ?string
    {
        return $this->string('maxPurchaseField');
    }

    public function mediaEnabled(): bool
    {
        return (bool) $this->systemConfig->get(self::CONFIG_PREFIX . 'mediaEnabled');
    }

    /**
     * Rechnungen und Gutschriften zu Bestellungen von Gute Verpackung senden; nur ausdruecklich aus = aus.
     */
    public function invoicesEnabled(): bool
    {
        // auch "false"/"0" als Text (z. B. per Konsole ohne --json gesetzt) zaehlt als aus
        return !\in_array($this->systemConfig->get(self::CONFIG_PREFIX . 'invoicesEnabled'), [false, 0, '0', 'false'], true);
    }

    public function ordersEnabled(): bool
    {
        return (bool) $this->systemConfig->get(self::CONFIG_PREFIX . 'ordersEnabled');
    }

    public function orderSalesChannelId(): ?string
    {
        return $this->string('orderSalesChannelId');
    }

    public function orderCustomerId(): ?string
    {
        return $this->string('orderCustomerId');
    }

    public function orderPaymentMethodId(): ?string
    {
        return $this->string('orderPaymentMethodId');
    }

    public function orderShippingMethodId(): ?string
    {
        return $this->string('orderShippingMethodId');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastSync(): ?array
    {
        return $this->status('lastSync');
    }

    /**
     * @param array<string, mixed> $status
     */
    public function saveLastSync(array $status): void
    {
        $this->systemConfig->set(self::STATUS_PREFIX . 'lastSync', $status);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastFetch(): ?array
    {
        return $this->status('lastFetch');
    }

    /**
     * @param array<string, mixed> $status
     */
    public function saveLastFetch(array $status): void
    {
        $this->systemConfig->set(self::STATUS_PREFIX . 'lastFetch', $status);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function status(string $key): ?array
    {
        $value = $this->systemConfig->get(self::STATUS_PREFIX . $key);

        return \is_array($value) ? $value : null;
    }

    private function string(string $key): ?string
    {
        $value = $this->systemConfig->get(self::CONFIG_PREFIX . $key);

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
