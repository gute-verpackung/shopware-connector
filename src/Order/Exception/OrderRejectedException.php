<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order\Exception;

use GuteVerpackung\SupplierConnector\Order\OrderException;

/**
 * Die Bestellung kann in diesem Shop nicht ausgefuehrt werden. Die Meldung
 * geht als Ablehnungsgrund an Gute Verpackung - anders als ein technischer
 * Fehler, der beim naechsten Abruf erneut versucht wird.
 */
final class OrderRejectedException extends OrderException
{
}
