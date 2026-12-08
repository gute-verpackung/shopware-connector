<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Shipment;

use GuteVerpackung\SupplierConnector\Shipment\TrackingCodes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(TrackingCodes::class)]
final class TrackingCodesTest extends TestCase
{
    public function testNumericCodesStayText(): void
    {
        $codes = TrackingCodes::fromDeliveryColumns(['["123456789012", "00340434161234567890"]']);

        static::assertSame(['123456789012', '00340434161234567890'], $codes);
        static::assertSame('["123456789012","00340434161234567890"]', json_encode($codes));
    }

    public function testLeadingZerosAndLongNumbersArriveIntact(): void
    {
        $codes = TrackingCodes::fromDeliveryColumns(['["0123", "12345678901234567890123"]']);

        static::assertSame('["0123","12345678901234567890123"]', json_encode($codes));
    }

    public function testCodesOfAllDeliveriesAreMergedWithoutDuplicates(): void
    {
        $codes = TrackingCodes::fromDeliveryColumns([
            '["JJD0001", " 123456789012 ", ""]',
            '["123456789012", "JJD0002"]',
            null,
            'kaputt',
        ]);

        static::assertSame(['JJD0001', '123456789012', 'JJD0002'], $codes);
    }
}
