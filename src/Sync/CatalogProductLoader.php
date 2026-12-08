<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Config\MaxPurchaseSource;
use GuteVerpackung\SupplierConnector\Config\PriceSource;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\ProductStream\Service\AbstractProductStreamBuilder;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;

/**
 * Liest die Produkte der gewaehlten Produktgruppe mit allem, was der
 * Abgleich braucht.
 *
 * @phpstan-import-type Image from ConnectorClient
 */
final readonly class CatalogProductLoader
{
    /**
     * Klein halten: der Abgleich laeuft im Queue-Worker, dessen Speicher begrenzt ist.
     */
    private const PAGE_SIZE = 100;

    /**
     * @param EntityRepository<ProductCollection> $productRepository
     */
    public function __construct(
        private EntityRepository $productRepository,
        private AbstractProductStreamBuilder $productStreamBuilder,
        private ProductNumberResolver $numberResolver,
        private ConnectorSettings $settings,
    ) {
    }

    /**
     * @return list<CatalogProduct>
     */
    public function load(string $productStreamId, Context $context): array
    {
        // Mit Vererbung: eine Variante ohne eigenen Preis hat den des Vaters.
        $context = clone $context;
        $context->setConsiderInheritance(true);

        $ruleId = $this->settings->priceSource() === PriceSource::Rule ? $this->settings->priceRuleId() : null;
        $withImages = $this->settings->mediaEnabled();
        // Die Produktgruppe einmal laden, jede Seite bekommt eine frische Kopie:
        // search() darf das Criteria-Objekt veraendern.
        $streamCriteria = new Criteria();
        $this->productStreamBuilder->enrichCriteria($streamCriteria, $productStreamId, $context);
        $products = [];
        $offset = 0;

        do {
            $criteria = $this->criteria($streamCriteria, $ruleId, $withImages)->setOffset($offset);
            $result = $this->productRepository->search($criteria, $context);

            foreach ($result->getEntities() as $product) {
                $products[] = new CatalogProduct(
                    $this->numberResolver->numberOf($product),
                    $this->tiers($product, $ruleId),
                    (int) $product->getAvailableStock(),
                    $this->maxPurchase($product),
                    $withImages ? $this->images($product) : [],
                );
            }

            $offset += self::PAGE_SIZE;
        } while ($result->count() === self::PAGE_SIZE);

        return $products;
    }

    private function criteria(Criteria $streamCriteria, ?string $ruleId, bool $withImages): Criteria
    {
        $criteria = (clone $streamCriteria)
            // Vaterartikel mit Varianten verkauft niemand, nur die Varianten.
            ->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new EqualsFilter('childCount', 0),
                new EqualsFilter('childCount', null),
            ]))
            ->addFilter(new EqualsFilter('active', true))
            ->setLimit(self::PAGE_SIZE);

        // Nur die Staffeln der gewaehlten Regel: Shops mit vielen Regelpreisen
        // (z. B. je Lieferzone) laden sonst ein Vielfaches und sprengen den Speicher.
        if ($ruleId !== null) {
            $criteria->getAssociation('prices')->addFilter(new EqualsFilter('ruleId', $ruleId));
        }

        if ($withImages) {
            $criteria->addAssociation('cover.media');
            $criteria->addAssociation('media.media');
            $criteria->getAssociation('media')->addSorting(new FieldSorting('position'));
        }

        if ($this->settings->maxPurchaseSource() === MaxPurchaseSource::Property) {
            $criteria->addAssociation('properties.group');
        }

        return $criteria;
    }

    /**
     * Nettopreise je Staffel: unter einer Regel deren Staffeln, sonst (oder
     * wenn das Produkt dort keine hat) der Standardpreis ab 1.
     *
     * @return array<int, float>
     */
    private function tiers(ProductEntity $product, ?string $ruleId): array
    {
        $tiers = [];

        if ($ruleId !== null) {
            foreach ($product->getPrices() ?? [] as $price) {
                $net = $price->getRuleId() === $ruleId ? $price->getPrice()->getCurrencyPrice(Defaults::CURRENCY)?->getNet() : null;

                if ($net !== null) {
                    $tiers[$price->getQuantityStart()] = $net;
                }
            }
        }

        if ($tiers === []) {
            $net = $product->getPrice()?->getCurrencyPrice(Defaults::CURRENCY)?->getNet();

            if ($net !== null) {
                $tiers[1] = $net;
            }
        }

        return $tiers;
    }

    /**
     * Rohwert der maximalen Abnahme aus der gewaehlten Quelle.
     */
    private function maxPurchase(ProductEntity $product): mixed
    {
        $field = trim((string) $this->settings->maxPurchaseField());

        return match ($this->settings->maxPurchaseSource()) {
            MaxPurchaseSource::Off => null,
            MaxPurchaseSource::MaxPurchase => $product->getMaxPurchase(),
            MaxPurchaseSource::CustomField => $field === '' ? null : ($product->getTranslation('customFields')[$field] ?? $product->getCustomFields()[$field] ?? null),
            MaxPurchaseSource::Property => $this->propertyValue($product, $field),
        };
    }

    private function propertyValue(ProductEntity $product, string $groupName): mixed
    {
        foreach ($product->getProperties() ?? [] as $option) {
            if (mb_strtolower((string) $option->getGroup()?->getTranslation('name')) === mb_strtolower($groupName)) {
                return $option->getTranslation('name');
            }
        }

        return null;
    }

    /**
     * Titelbild zuerst, dann in der gepflegten Reihenfolge. Eine Variante
     * ohne eigene Bilder hat die des Vaters.
     *
     * @return list<Image>
     */
    private function images(ProductEntity $product): array
    {
        $images = [];
        $coverId = $product->getCover()?->getMediaId();

        foreach ($product->getMedia() ?? [] as $productMedia) {
            $media = $productMedia->getMedia();

            if ($media === null || $media->getUrl() === '' || !str_starts_with((string) $media->getMimeType(), 'image/')) {
                continue;
            }

            $image = [
                'url' => $media->getUrl(),
                'alt' => $media->getTranslation('alt') ?: $media->getTranslation('title') ?: null,
                // Aendert sich die Datei, aendert sich die Pruefsumme - dann laedt Gute Verpackung neu.
                'checksum' => $media->getFileHash() ?? ($media->getId() . '-' . $media->getUploadedAt()?->getTimestamp()),
            ];

            if ($media->getId() === $coverId) {
                array_unshift($images, $image);
            } else {
                $images[] = $image;
            }
        }

        return $images;
    }
}
