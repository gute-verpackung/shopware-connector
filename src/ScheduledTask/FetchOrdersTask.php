<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class FetchOrdersTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'gvc.fetch_orders';
    }

    /**
     * Der Endkunde wartet, und Gute Verpackung meldet nach 30 Minuten.
     */
    public static function getDefaultInterval(): int
    {
        return self::MINUTELY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
