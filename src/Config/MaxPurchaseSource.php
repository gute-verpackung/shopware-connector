<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Config;

enum MaxPurchaseSource: string
{
    case MaxPurchase = 'maxPurchase';
    case CustomField = 'customField';
    case Property = 'property';
    case Off = 'off';
}
