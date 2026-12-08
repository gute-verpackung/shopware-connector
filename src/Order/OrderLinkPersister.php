<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * gvc_order_link: welche Bestellung von Gute Verpackung welche Bestellung
 * hier geworden ist.
 *
 * Der eindeutige Schluessel auf remote_order_id ist der Schutz gegen
 * doppelte Bestellungen - nicht eine Abfrage vorher.
 */
final readonly class OrderLinkPersister
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Bestellnummer in diesem Shop, falls die Bestellung schon angelegt ist.
     */
    public function orderNumberFor(string $remoteOrderId): ?string
    {
        $orderNumber = $this->connection->fetchOne(
            'SELECT order_number FROM gvc_order_link WHERE remote_order_id = :remoteOrderId',
            ['remoteOrderId' => $remoteOrderId],
        );

        return \is_string($orderNumber) ? $orderNumber : null;
    }

    public function remoteOrderIdFor(string $orderId): ?string
    {
        $remoteOrderId = $this->connection->fetchOne(
            'SELECT remote_order_id FROM gvc_order_link WHERE order_id = :orderId',
            ['orderId' => Uuid::fromHexToBytes($orderId)],
        );

        return \is_string($remoteOrderId) ? $remoteOrderId : null;
    }

    /**
     * Beansprucht die Bestellung fuer diesen Lauf. Muss in derselben
     * Transaktion wie das Anlegen der Bestellung laufen.
     *
     * @throws OrderException wenn ein anderer Lauf schneller war
     */
    public function claim(string $remoteOrderId, ?string $remoteOrderNumber): void
    {
        try {
            $this->connection->insert('gvc_order_link', [
                'id' => Uuid::randomBytes(),
                'remote_order_id' => $remoteOrderId,
                'remote_order_number' => $remoteOrderNumber,
                'created_at' => self::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw OrderException::alreadyInProgress();
        }
    }

    public function attach(string $remoteOrderId, string $orderId, string $orderNumber): void
    {
        $this->connection->update(
            'gvc_order_link',
            ['order_id' => Uuid::fromHexToBytes($orderId), 'order_number' => $orderNumber],
            ['remote_order_id' => $remoteOrderId],
        );
    }

    public function markAccepted(string $remoteOrderId): void
    {
        $this->connection->update(
            'gvc_order_link',
            ['accepted_at' => self::now()],
            ['remote_order_id' => $remoteOrderId],
        );
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
