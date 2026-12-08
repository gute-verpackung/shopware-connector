<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Config\StockMode;

/**
 * Baut aus Produktdaten die Zeilen fuer Preise, Bestand und Bilder. Ohne
 * Datenbank, damit die Regeln pruefbar bleiben: an ihnen haengt, was Gute
 * Verpackung beim Lieferanten einkauft.
 */
final readonly class CatalogRowBuilder
{
    private const MAX_IMAGES_PER_PRODUCT = 10;

    /**
     * @param list<CatalogProduct> $products
     */
    public function build(array $products, float $discountPercent, StockMode $stockMode, int $flagValue): CatalogRows
    {
        $prices = [];
        $stock = [];
        $media = [];
        $skipped = [];
        $seen = [];
        $factor = 1 - max(0.0, min(100.0, $discountPercent)) / 100;

        foreach ($products as $product) {
            $number = trim((string) $product->number);

            if ($number === '') {
                $skipped[] = 'Produkt ohne Artikelnummer uebersprungen';
                continue;
            }

            // Zwei Produkte mit derselben Nummer waeren bei Gute Verpackung
            // ein Artikel mit zwei Preisen - das erste gewinnt.
            if (isset($seen[$number])) {
                $skipped[] = \sprintf('Nummer "%s" doppelt vergeben, zweites Produkt uebersprungen', $number);
                continue;
            }

            $seen[$number] = true;

            $tiers = $product->tiers;
            ksort($tiers);

            if ($tiers === []) {
                $skipped[] = \sprintf('"%s" hat keinen Preis', $number);
            }

            foreach ($tiers as $quantity => $net) {
                $prices[] = ['number' => $number, 'quantity' => max(1, $quantity), 'price' => round($net * $factor, 4)];
            }

            $maxPurchase = self::quantity($product->maxPurchase);

            $available = match ($stockMode) {
                StockMode::Off => null,
                StockMode::Available => max(0, $product->available),
                StockMode::Flag => $product->available > 0 ? max(0, $flagValue) : 0,
            };

            if ($available !== null) {
                $stock[] = ['number' => $number, 'stock' => $available, 'maxPurchase' => $maxPurchase];
            }

            $media[] = ['number' => $number, 'images' => \array_slice($product->images, 0, self::MAX_IMAGES_PER_PRODUCT)];
        }

        return new CatalogRows($prices, $stock, $media, $skipped);
    }

    /**
     * Menge aus einem Feld, wie Menschen es pflegen: 500, "500", "1.000"
     * oder "max. 500 Stueck". 0, leer oder ohne Zahl heisst "keine Grenze".
     */
    public static function quantity(mixed $value): ?int
    {
        if (\is_int($value) || \is_float($value)) {
            $number = (int) $value;
        } elseif (\is_string($value) && preg_match('/\d[\d.\s]*/u', $value, $match) === 1) {
            $number = (int) preg_replace('/\D/', '', $match[0]);
        } else {
            return null;
        }

        return $number >= 1 ? $number : null;
    }
}
