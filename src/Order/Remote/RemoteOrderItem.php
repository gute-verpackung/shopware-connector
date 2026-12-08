<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order\Remote;

final readonly class RemoteOrderItem
{
    public function __construct(
        public string $supplierProductNumber,
        public ?string $label,
        public int $quantity,
        public ?float $expectedUnitPrice,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            trim((string) ($data['supplierProductNumber'] ?? '')),
            isset($data['label']) ? (string) $data['label'] : null,
            (int) ($data['quantity'] ?? 0),
            isset($data['expectedUnitPrice']) ? (float) $data['expectedUnitPrice'] : null,
        );
    }
}
