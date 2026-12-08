<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order\Remote;

/**
 * Eine Dropshipping-Bestellung, wie GET /orders sie liefert.
 */
final readonly class RemoteOrder
{
    /**
     * @param list<RemoteOrderItem> $items
     */
    public function __construct(
        public string $id,
        public ?string $orderNumber,
        public RemoteDeliveryAddress $deliveryAddress,
        public array $items,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $items = [];

        foreach (\is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
            if (\is_array($item)) {
                $items[] = RemoteOrderItem::fromArray($item);
            }
        }

        return new self(
            (string) ($data['id'] ?? ''),
            isset($data['orderNumber']) ? (string) $data['orderNumber'] : null,
            RemoteDeliveryAddress::fromArray(\is_array($data['deliveryAddress'] ?? null) ? $data['deliveryAddress'] : []),
            $items,
        );
    }

    /**
     * Wie die Bestellung in Meldungen heisst: die Nummer von Gute Verpackung, sonst die ID.
     */
    public function label(): string
    {
        return $this->orderNumber ?? $this->id;
    }
}
