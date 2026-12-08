<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * gvc_order_link: welche Bestellung von Gute Verpackung welche Bestellung
 * hier geworden ist. Der eindeutige Schluessel auf remote_order_id ist der
 * Schutz gegen doppelte Bestellungen - nicht eine Abfrage vorher.
 *
 * gvc_outbox: Versandmeldungen, die noch zu Gute Verpackung muessen. Eine
 * kurze Stoerung dort verliert so keine Sendungsnummer.
 */
class Migration1790170000CreateConnectorTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1790170000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `gvc_order_link` (
                `id` BINARY(16) NOT NULL,
                `remote_order_id` VARCHAR(32) NOT NULL,
                `remote_order_number` VARCHAR(64) NULL,
                `order_id` BINARY(16) NULL,
                `order_number` VARCHAR(64) NULL,
                `accepted_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.gvc_order_link.remote_order_id` (`remote_order_id`),
                KEY `idx.gvc_order_link.order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `gvc_outbox` (
                `id` BINARY(16) NOT NULL,
                `remote_order_id` VARCHAR(32) NOT NULL,
                `payload` JSON NOT NULL,
                `attempts` INT NOT NULL DEFAULT 0,
                `next_attempt_at` DATETIME(3) NOT NULL,
                `sent_at` DATETIME(3) NULL,
                `last_error` VARCHAR(500) NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx.gvc_outbox.pending` (`sent_at`, `next_attempt_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }
}
