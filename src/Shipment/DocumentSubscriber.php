<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

use Doctrine\DBAL\Connection;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\OrderLinkPersister;
use Shopware\Core\Checkout\Document\DocumentDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Merkt neue Rechnungen, Gutschriften und Stornorechnungen zu Bestellungen von Gute Verpackung zum Senden vor.
 * Abschaltbar in der Plugin-Konfiguration ("Rechnungen und Gutschriften senden"). Gesendet wird aus der Outbox.
 */
final readonly class DocumentSubscriber implements EventSubscriberInterface
{
    /**
     * Belegarten, die Gute Verpackung bekommt (PDF, ZUGFeRD im PDF oder reines XML).
     */
    public const TYPES = [
        'invoice', 'credit_note', 'storno',
        'zugferd_invoice', 'zugferd_embedded_invoice',
        'zugferd_credit_note', 'zugferd_embedded_credit_note',
        'zugferd_cancellation_invoice', 'zugferd_embedded_cancellation_invoice',
    ];

    public function __construct(
        private OrderLinkPersister $links,
        private ShipmentOutbox $outbox,
        private ConnectorSettings $settings,
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [DocumentDefinition::ENTITY_NAME . '.written' => 'onDocumentWritten'];
    }

    public function onDocumentWritten(EntityWrittenEvent $event): void
    {
        if (!$this->settings->invoicesEnabled()) {
            return;
        }

        foreach ($event->getWriteResults() as $result) {
            $documentId = $result->getPrimaryKey();

            if ($result->getOperation() !== EntityWriteResult::OPERATION_INSERT || !\is_string($documentId)) {
                continue;
            }

            $document = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(document.order_id)) AS order_id, type.technical_name AS type
                   FROM document JOIN document_type type ON type.id = document.document_type_id
                  WHERE document.id = :id',
                ['id' => Uuid::fromHexToBytes($documentId)],
            );

            if ($document === false || !\in_array($document['type'], self::TYPES, true)) {
                continue;
            }

            $remoteOrderId = $this->links->remoteOrderIdFor((string) $document['order_id']);

            // Keine Bestellung von Gute Verpackung, nichts zu senden.
            if ($remoteOrderId !== null) {
                $this->outbox->enqueueDocument($remoteOrderId, (string) $document['order_id'], $documentId);
            }
        }
    }
}
