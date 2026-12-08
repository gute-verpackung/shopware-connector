<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Order;

use GuteVerpackung\SupplierConnector\Order\Exception\OrderRejectedException;
use GuteVerpackung\SupplierConnector\Order\OrderException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Ablehnungsgruende gehen woertlich an Gute Verpackung.
 *
 * @internal
 */
#[CoversClass(OrderException::class)]
final class OrderExceptionTest extends TestCase
{
    public function testRejectionReasonsAreReadableAndCarryOutsideTextVerbatim(): void
    {
        $exception = OrderException::unknownNumber('A-{{ x }}-$1');

        static::assertInstanceOf(OrderRejectedException::class, $exception);
        static::assertSame('Artikelnummer "A-{{ x }}-$1" gibt es in diesem Shop nicht', $exception->getMessage());
        static::assertSame(OrderException::ORDER_REJECTED, $exception->getErrorCode());

        static::assertSame('Position "?" ohne Artikelnummer', OrderException::itemWithoutNumber(null)->getMessage());
        static::assertSame('Lieferland "?" ist in diesem Shop nicht angelegt', OrderException::unknownCountry('')->getMessage());
        static::assertSame(
            'Artikel A-1 nicht in der gewuenschten Menge bestellbar (product-out-of-stock)',
            OrderException::notOrderable('A-1', 'product-out-of-stock')->getMessage(),
        );
    }

    public function testTechnicalProblemsAreNoRejection(): void
    {
        static::assertNotInstanceOf(OrderRejectedException::class, OrderException::alreadyInProgress());
        static::assertNotInstanceOf(OrderRejectedException::class, OrderException::incompleteConfiguration());
    }
}
