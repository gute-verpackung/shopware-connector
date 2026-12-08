<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Shipment;

use GuteVerpackung\SupplierConnector\Shipment\OutboxEntry;
use GuteVerpackung\SupplierConnector\Shipment\ShipmentOutbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ShipmentOutbox::class)]
#[CoversClass(OutboxEntry::class)]
final class ShipmentOutboxTest extends TestCase
{
    public function testRetriesBackOffExponentiallyUpToSixHours(): void
    {
        static::assertSame(120, ShipmentOutbox::retryDelay(1));
        static::assertSame(240, ShipmentOutbox::retryDelay(2));
        static::assertSame(15360, ShipmentOutbox::retryDelay(8));
        static::assertSame(21600, ShipmentOutbox::retryDelay(9));
        static::assertSame(21600, ShipmentOutbox::retryDelay(1000));
    }

    public function testAnEntryIsReadFromItsRow(): void
    {
        $entry = OutboxEntry::fromRow([
            'id' => 'bytes',
            'remote_order_id' => 'r1',
            'payload' => '{"orderId":"0190a1b2c3d4e5f60718293a4b5c6d7e","shippedAt":"2026-12-01T10:00:00+01:00"}',
            'attempts' => '2',
        ]);

        static::assertSame('r1', $entry->remoteOrderId);
        static::assertSame('0190a1b2c3d4e5f60718293a4b5c6d7e', $entry->orderId);
        static::assertSame('2026-12-01T10:00:00+01:00', $entry->shippedAt);
        static::assertSame(2, $entry->attempts);
    }

    public function testABrokenPayloadStillSendsTheNotice(): void
    {
        $entry = OutboxEntry::fromRow(['id' => 'bytes', 'remote_order_id' => 'r1', 'payload' => 'kaputt', 'attempts' => 0]);

        static::assertNull($entry->orderId);
        static::assertNull($entry->shippedAt);
    }
}
