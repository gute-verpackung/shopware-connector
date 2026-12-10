<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

final readonly class OutboxEntry
{
    public function __construct(
        public string $id,
        public string $remoteOrderId,
        public ?string $orderId,
        public ?string $shippedAt,
        public int $attempts,
        public ?string $documentId = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $payload = json_decode((string) $row['payload'], true);
        $payload = \is_array($payload) ? $payload : [];

        return new self(
            (string) $row['id'],
            (string) $row['remote_order_id'],
            isset($payload['orderId']) ? (string) $payload['orderId'] : null,
            isset($payload['shippedAt']) ? (string) $payload['shippedAt'] : null,
            (int) $row['attempts'],
            isset($payload['documentId']) ? (string) $payload['documentId'] : null,
        );
    }
}
