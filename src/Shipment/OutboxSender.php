<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

use Doctrine\DBAL\Connection;
use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Api\ConnectorException;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Schickt faellige Versandmeldungen mit Sendungsnummern und Versanddienst
 * an Gute Verpackung.
 */
final readonly class OutboxSender
{
    private const BATCH_SIZE = 50;

    public function __construct(
        private ShipmentOutbox $outbox,
        private ConnectorClient $client,
        private Connection $connection,
    ) {
    }

    /**
     * @return array{sent: int, failed: int}
     */
    public function send(): array
    {
        $sent = 0;
        $failed = 0;

        foreach ($this->outbox->due(self::BATCH_SIZE) as $entry) {
            $orderId = $entry->orderId !== null && Uuid::isValid($entry->orderId) ? $entry->orderId : null;

            try {
                $this->client->shipment($entry->remoteOrderId, [
                    'trackingCodes' => $orderId !== null ? $this->trackingCodes($orderId) : [],
                    'carrier' => $orderId !== null ? $this->carrier($orderId) : null,
                    'shippedAt' => $entry->shippedAt,
                ]);

                $this->outbox->markSent($entry);
                ++$sent;
            } catch (ConnectorException $exception) {
                $this->outbox->markFailed($entry, $exception->getMessage());
                ++$failed;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @return list<string>
     */
    private function trackingCodes(string $orderId): array
    {
        return TrackingCodes::fromDeliveryColumns($this->connection->fetchFirstColumn(
            'SELECT tracking_codes FROM order_delivery WHERE order_id = :orderId AND version_id = :liveVersion',
            ['orderId' => Uuid::fromHexToBytes($orderId), 'liveVersion' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ));
    }

    private function carrier(string $orderId): ?string
    {
        $name = $this->connection->fetchOne(
            'SELECT method_translation.name FROM order_delivery delivery
               JOIN shipping_method_translation method_translation ON method_translation.shipping_method_id = delivery.shipping_method_id
              WHERE delivery.order_id = :orderId AND delivery.version_id = :liveVersion
              LIMIT 1',
            ['orderId' => Uuid::fromHexToBytes($orderId), 'liveVersion' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return \is_string($name) ? $name : null;
    }
}
