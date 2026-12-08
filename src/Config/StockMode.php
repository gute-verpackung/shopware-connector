<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Config;

enum StockMode: string
{
    case Off = 'off';
    case Available = 'available';
    /**
     * Meldet statt der echten Menge einen festen Wert oder 0.
     */
    case Flag = 'flag';
}
