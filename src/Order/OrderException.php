<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use GuteVerpackung\SupplierConnector\Order\Exception\OrderRejectedException;
use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

class OrderException extends HttpException
{
    public const ORDER_REJECTED = 'GV_CONNECTOR__ORDER_REJECTED';
    public const INCOMPLETE_CONFIGURATION = 'GV_CONNECTOR__ORDER_CONFIGURATION_INCOMPLETE';
    public const ALREADY_IN_PROGRESS = 'GV_CONNECTOR__ORDER_ALREADY_IN_PROGRESS';

    public static function itemWithoutNumber(?string $label): OrderRejectedException
    {
        return self::rejected(\sprintf('Position "%s" ohne Artikelnummer', $label ?? '?'));
    }

    public static function noItems(): OrderRejectedException
    {
        return self::rejected('Bestellung ohne Positionen');
    }

    public static function unknownNumber(string $number): OrderRejectedException
    {
        return self::rejected(\sprintf('Artikelnummer "%s" gibt es in diesem Shop nicht', $number));
    }

    public static function inactiveProduct(string $number): OrderRejectedException
    {
        return self::rejected(\sprintf('Artikel "%s" ist deaktiviert', $number));
    }

    public static function missingQuantity(string $number): OrderRejectedException
    {
        return self::rejected(\sprintf('Menge fuer "%s" fehlt', $number));
    }

    public static function notOrderable(string $number, string $reason): OrderRejectedException
    {
        return self::rejected(\sprintf('Artikel %s nicht in der gewuenschten Menge bestellbar (%s)', $number, $reason));
    }

    public static function unknownCountry(string $iso): OrderRejectedException
    {
        return self::rejected(\sprintf('Lieferland "%s" ist in diesem Shop nicht angelegt', $iso !== '' ? $iso : '?'));
    }

    public static function incompleteConfiguration(): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            self::INCOMPLETE_CONFIGURATION,
            'Verkaufskanal oder Kunde fuer Bestellungen fehlt in der Konfiguration.',
        );
    }

    public static function alreadyInProgress(): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::ALREADY_IN_PROGRESS,
            'Bestellung wird gerade von einem anderen Lauf angelegt.',
        );
    }

    /**
     * Die Gruende enthalten Artikelnummern und Bezeichnungen von aussen,
     * darum fertig formatiert und ohne Platzhalter-Parameter.
     */
    private static function rejected(string $reason): OrderRejectedException
    {
        return new OrderRejectedException(Response::HTTP_UNPROCESSABLE_ENTITY, self::ORDER_REJECTED, $reason);
    }
}
