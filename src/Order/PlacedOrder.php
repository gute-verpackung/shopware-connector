<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

final readonly class PlacedOrder
{
    /**
     * @param array<string, float> $unitPrices Produkt-ID => Nettopreis je Stueck
     */
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public array $unitPrices,
    ) {
    }
}
