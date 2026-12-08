<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Config;

enum PriceSource: string
{
    case Default = 'default';
    case Rule = 'rule';
}
