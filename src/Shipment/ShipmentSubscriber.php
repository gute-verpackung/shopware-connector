<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

use Doctrine\DBAL\Connection;
use GuteVerpackung\SupplierConnector\Order\OrderLinkPersister;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Merkt Versandmeldungen fuer Gute Verpackung vor.
 *
 * Zwei Ausloeser, weil im Alltag beide Reihenfolgen vorkommen: erst
 * "versendet", dann die Sendungsnummer - oder umgekehrt. Gesendet wird aus
 * der Outbox, nicht hier: eine Stoerung bei Gute Verpackung darf das Setzen
 * des Lieferstatus nicht aufhalten und keine Nummer verlieren.
 */
final readonly class ShipmentSubscriber implements EventSubscriberInterface
{
    private const SHIPPED_STATES = [OrderDeliveryStates::STATE_SHIPPED, OrderDeliveryStates::STATE_PARTIALLY_SHIPPED];

    public function __construct(
        private OrderLinkPersister $links,
        private ShipmentOutbox $outbox,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [OrderDeliveryDefinition::ENTITY_NAME . '.written' => 'onDeliveryWritten'];

        foreach (self::SHIPPED_STATES as $state) {
            $events['state_enter.order_delivery.state.' . $state] = 'onShipped';
        }

        return $events;
    }

    public function onShipped(OrderStateMachineStateChangeEvent $event): void
    {
        $this->enqueue($event->getOrderId());
    }

    /**
     * Sendungsnummer nachgetragen, waehrend die Lieferung schon versendet ist.
     */
    public function onDeliveryWritten(EntityWrittenEvent $event): void
    {
        foreach ($event->getWriteResults() as $result) {
            $deliveryId = $result->getPrimaryKey();

            if (!\array_key_exists('trackingCodes', $result->getPayload()) || !\is_string($deliveryId)) {
                continue;
            }

            $delivery = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(delivery.order_id)) AS order_id, machine_state.technical_name AS state
                   FROM order_delivery delivery
                   JOIN state_machine_state machine_state ON machine_state.id = delivery.state_id
                  WHERE delivery.id = :deliveryId AND delivery.version_id = :liveVersion',
                ['deliveryId' => Uuid::fromHexToBytes($deliveryId), 'liveVersion' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );

            if ($delivery !== false && \in_array($delivery['state'], self::SHIPPED_STATES, true)) {
                $this->enqueue((string) $delivery['order_id']);
            }
        }
    }

    private function enqueue(string $orderId): void
    {
        $remoteOrderId = $this->links->remoteOrderIdFor($orderId);

        // Keine Bestellung von Gute Verpackung, nichts zu melden.
        if ($remoteOrderId !== null) {
            $this->outbox->enqueue($remoteOrderId, $orderId);
        }
    }
}
