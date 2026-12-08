<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Config;

/**
 * Welches Feld eines Produkts die Artikelnummer ist, unter der Gute
 * Verpackung den Artikel fuehrt. Werte wie in config.xml.
 */
enum NumberSource: string
{
    case ProductNumber = 'productNumber';
    case Ean = 'ean';
    case ManufacturerNumber = 'manufacturerNumber';
    case CustomField = 'customField';
}
