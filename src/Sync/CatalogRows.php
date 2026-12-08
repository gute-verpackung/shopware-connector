<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;

/**
 * @phpstan-import-type PriceRow from ConnectorClient
 * @phpstan-import-type StockRow from ConnectorClient
 * @phpstan-import-type MediaRow from ConnectorClient
 */
final readonly class CatalogRows
{
    /**
     * @param list<PriceRow> $prices
     * @param list<StockRow> $stock
     * @param list<MediaRow> $media
     * @param list<string> $skipped Hinweise fuer den Admin
     */
    public function __construct(
        public array $prices,
        public array $stock,
        public array $media,
        public array $skipped,
    ) {
    }

    public function productCount(): int
    {
        return \count(array_unique(array_column($this->prices, 'number')));
    }
}
