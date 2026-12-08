<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;

/**
 * Was der Abgleich von einem Produkt braucht, losgeloest vom DAL.
 *
 * @phpstan-import-type Image from ConnectorClient
 */
final readonly class CatalogProduct
{
    /**
     * @param array<int, float> $tiers ab Menge => Nettopreis vor Rabatt
     * @param mixed $maxPurchase Rohwert, gelesen von CatalogRowBuilder::quantity()
     * @param list<Image> $images
     */
    public function __construct(
        public ?string $number,
        public array $tiers,
        public int $available,
        public mixed $maxPurchase = null,
        public array $images = [],
    ) {
    }
}
