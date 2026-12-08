<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Shipment;

/**
 * Sendungsnummern aller Lieferungen einer Bestellung, ohne Doppelte.
 *
 * Bleiben immer Text: als Array-Schluessel wuerde PHP eine rein numerische
 * Nummer wie "123456789012" zur Zahl machen, und die ginge als JSON-Zahl raus.
 */
final class TrackingCodes
{
    /**
     * @param iterable<mixed> $jsonColumns order_delivery.tracking_codes je Lieferung
     *
     * @return list<string>
     */
    public static function fromDeliveryColumns(iterable $jsonColumns): array
    {
        $codes = [];

        foreach ($jsonColumns as $json) {
            $decoded = json_decode((string) $json, true);

            foreach (\is_array($decoded) ? $decoded : [] as $code) {
                if (\is_string($code) && trim($code) !== '') {
                    $codes[] = trim($code);
                }
            }
        }

        return array_values(array_unique($codes));
    }
}
