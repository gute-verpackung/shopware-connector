<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class SyncCatalogTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'gvc.sync_catalog';
    }

    /**
     * Preise aendern sich selten, Bestand oefter.
     */
    public static function getDefaultInterval(): int
    {
        return self::HOURLY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
