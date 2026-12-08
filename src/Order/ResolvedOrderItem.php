<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrderItem;

/**
 * Eine Position von Gute Verpackung und das Produkt dieses Shops dazu.
 */
final readonly class ResolvedOrderItem
{
    public function __construct(
        public string $productId,
        public RemoteOrderItem $item,
    ) {
    }
}
