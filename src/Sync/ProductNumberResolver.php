<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Config\NumberSource;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\Filter;

/**
 * Welche Nummer eines Produkts Gute Verpackung sieht, in beide Richtungen:
 * beim Abgleich die Nummer eines Produkts, bei einer Bestellung das Produkt
 * zu einer Nummer. Eine Stelle, damit beide Wege dieselbe Regel nutzen.
 */
final readonly class ProductNumberResolver
{
    public function __construct(
        private ConnectorSettings $settings,
    ) {
    }

    public function numberOf(ProductEntity $product): ?string
    {
        $value = match ($this->settings->numberSource()) {
            NumberSource::ProductNumber => $product->getProductNumber(),
            NumberSource::Ean => $product->getEan(),
            NumberSource::ManufacturerNumber => $product->getManufacturerNumber(),
            NumberSource::CustomField => $this->customFieldValue($product),
        };

        return \is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * @param list<string> $numbers
     */
    public function filterFor(array $numbers): Filter
    {
        $field = match ($this->settings->numberSource()) {
            NumberSource::ProductNumber => 'productNumber',
            NumberSource::Ean => 'ean',
            NumberSource::ManufacturerNumber => 'manufacturerNumber',
            NumberSource::CustomField => 'customFields.' . $this->customFieldName(),
        };

        return new EqualsAnyFilter($field, $numbers);
    }

    private function customFieldValue(ProductEntity $product): mixed
    {
        $name = $this->customFieldName();

        return $name === '' ? null : ($product->getTranslation('customFields')[$name] ?? $product->getCustomFields()[$name] ?? null);
    }

    /**
     * Nur Zeichen, die in einem Feldnamen vorkommen: der Name landet in
     * einem Suchpfad.
     */
    private function customFieldName(): string
    {
        return preg_replace('/[^a-zA-Z0-9_]/', '', (string) $this->settings->numberCustomField()) ?? '';
    }
}
