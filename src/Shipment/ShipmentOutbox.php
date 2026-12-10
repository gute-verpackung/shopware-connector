<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * gvc_outbox: Versandmeldungen, die noch zu Gute Verpackung muessen. Eine
 * kurze Stoerung dort verliert so keine Sendungsnummer.
 *
 * Vorgemerkt wird nur die Bestellung, nicht die Nummern: der Sender liest
 * sie beim Senden frisch, dann geht immer der letzte Stand raus.
 */
final readonly class ShipmentOutbox
{
    private const FIRST_RETRY_SECONDS = 60;

    /**
     * Laengste Pause zwischen zwei Versuchen: sechs Stunden.
     */
    private const MAX_RETRY_SECONDS = 21600;

    private const MAX_ERROR_LENGTH = 500;

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function enqueue(string $remoteOrderId, string $orderId): void
    {
        $now = new \DateTimeImmutable();

        $this->connection->insert('gvc_outbox', [
            'id' => Uuid::randomBytes(),
            'remote_order_id' => $remoteOrderId,
            'payload' => json_encode(['orderId' => $orderId, 'shippedAt' => $now->format(\DATE_ATOM)], \JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'next_attempt_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            'created_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    /**
     * Rechnung, Gutschrift oder Storno zum Senden vormerken; der Sender liest die Datei beim Senden.
     */
    public function enqueueDocument(string $remoteOrderId, string $orderId, string $documentId): void
    {
        $now = new \DateTimeImmutable();

        $this->connection->insert('gvc_outbox', [
            'id' => Uuid::randomBytes(),
            'remote_order_id' => $remoteOrderId,
            'payload' => json_encode(['orderId' => $orderId, 'documentId' => $documentId], \JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'next_attempt_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            'created_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    /**
     * @return list<OutboxEntry> die aeltesten faelligen Meldungen
     */
    public function due(int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, remote_order_id, payload, attempts FROM gvc_outbox
              WHERE sent_at IS NULL AND next_attempt_at <= :now
              ORDER BY created_at LIMIT ' . $limit,
            ['now' => self::now()],
        );

        return array_map(OutboxEntry::fromRow(...), $rows);
    }

    public function markSent(OutboxEntry $entry): void
    {
        $this->connection->update('gvc_outbox', ['sent_at' => self::now(), 'last_error' => null], ['id' => $entry->id]);
    }

    /**
     * Kommt eine Meldung nie an, bleibt sie mit dem letzten Fehler stehen.
     */
    public function markFailed(OutboxEntry $entry, string $error): void
    {
        $attempts = $entry->attempts + 1;
        $nextAttempt = new \DateTimeImmutable(\sprintf('+%d seconds', self::retryDelay($attempts)));

        $this->connection->update('gvc_outbox', [
            'attempts' => $attempts,
            'next_attempt_at' => $nextAttempt->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            'last_error' => mb_substr($error, 0, self::MAX_ERROR_LENGTH),
        ], ['id' => $entry->id]);
    }

    /**
     * Verdoppelt sich mit jedem Fehlversuch, bis zur Obergrenze.
     */
    public static function retryDelay(int $attempts): int
    {
        return min(self::MAX_RETRY_SECONDS, self::FIRST_RETRY_SECONDS * 2 ** min($attempts, 12));
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
