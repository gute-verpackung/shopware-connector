<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Order;

use GuteVerpackung\SupplierConnector\Order\Remote\RemoteDeliveryAddress;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrder;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrderItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(RemoteOrder::class)]
#[CoversClass(RemoteOrderItem::class)]
#[CoversClass(RemoteDeliveryAddress::class)]
final class RemoteOrderTest extends TestCase
{
    public function testAnOrderFromTheApiIsReadCompletely(): void
    {
        $order = RemoteOrder::fromArray([
            'id' => 'r1',
            'orderNumber' => 'GV-10001',
            'orderDate' => '2026-12-01T10:00:00+01:00',
            'customerNumber' => 'K-1',
            'deliveryAddress' => [
                'company' => 'Muster GmbH',
                'firstName' => 'Erika',
                'lastName' => 'Mustermann',
                'street' => 'Hauptstr. 1',
                'additional' => 'Hinterhaus',
                'zipcode' => '6020',
                'city' => 'Innsbruck',
                'countryIso' => 'at',
                'phone' => '+43 1',
            ],
            'items' => [
                ['lineItemId' => 'l1', 'supplierProductNumber' => ' A-1 ', 'label' => 'Karton', 'quantity' => 3, 'expectedUnitPrice' => 1.5],
                ['lineItemId' => 'l2', 'supplierProductNumber' => 'B-2', 'label' => 'Folie', 'quantity' => '2'],
            ],
        ]);

        static::assertSame('r1', $order->id);
        static::assertSame('GV-10001', $order->label());
        static::assertSame('AT', $order->deliveryAddress->countryIso);
        static::assertSame('Hinterhaus', $order->deliveryAddress->additional);
        static::assertEquals(new RemoteOrderItem('A-1', 'Karton', 3, 1.5), $order->items[0]);
        static::assertEquals(new RemoteOrderItem('B-2', 'Folie', 2, null), $order->items[1]);
    }

    public function testMissingFieldsDoNotBreakParsing(): void
    {
        $order = RemoteOrder::fromArray(['id' => 'r2', 'items' => 'kaputt']);

        static::assertSame('r2', $order->label());
        static::assertNull($order->orderNumber);
        static::assertSame([], $order->items);
        static::assertSame('', $order->deliveryAddress->countryIso);
        static::assertNull($order->deliveryAddress->company);
    }
}
