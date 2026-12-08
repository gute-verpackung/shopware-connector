<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use GuteVerpackung\SupplierConnector\Order\Exception\OrderRejectedException;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrder;
use GuteVerpackung\SupplierConnector\Sync\ProductNumberResolver;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

/**
 * Ordnet die Artikelnummern einer Bestellung den Produkten dieses Shops zu.
 *
 * Fehlt eines oder ist es inaktiv, wird die ganze Bestellung abgelehnt:
 * eine halbe Lieferung waere fuer den Endkunden schlimmer als eine klare
 * Absage.
 */
final readonly class OrderItemResolver
{
    /**
     * @param EntityRepository<ProductCollection> $productRepository
     */
    public function __construct(
        private EntityRepository $productRepository,
        private ProductNumberResolver $numberResolver,
    ) {
    }

    /**
     * @throws OrderRejectedException
     *
     * @return list<ResolvedOrderItem>
     */
    public function resolve(RemoteOrder $order, Context $context): array
    {
        $numbers = [];

        foreach ($order->items as $item) {
            if ($item->supplierProductNumber === '') {
                throw OrderException::itemWithoutNumber($item->label);
            }

            $numbers[$item->supplierProductNumber] = true;
        }

        if ($numbers === []) {
            throw OrderException::noItems();
        }

        // Numerische Nummern sind als Array-Schluessel zu int geworden.
        $products = $this->productsByNumber(array_map(strval(...), array_keys($numbers)), $context);
        $resolved = [];

        foreach ($order->items as $item) {
            $number = $item->supplierProductNumber;
            $product = $products[$number] ?? throw OrderException::unknownNumber($number);

            if (!$product->getActive()) {
                throw OrderException::inactiveProduct($number);
            }

            if ($item->quantity < 1) {
                throw OrderException::missingQuantity($number);
            }

            $resolved[] = new ResolvedOrderItem($product->getId(), $item);
        }

        return $resolved;
    }

    /**
     * @param list<string> $numbers
     *
     * @return array<string, ProductEntity>
     */
    private function productsByNumber(array $numbers, Context $context): array
    {
        $criteria = (new Criteria())
            ->addFilter($this->numberResolver->filterFor($numbers))
            // Eine Nummer kann mehrfach vorkommen (Varianten, doppelt gepflegt).
            ->setLimit(\count($numbers) * 2 + 10);

        // Mit Vererbung: "aktiv" und die Nummernfelder erbt eine Variante vom Vater.
        $context = clone $context;
        $context->setConsiderInheritance(true);

        $products = [];

        foreach ($this->productRepository->search($criteria, $context)->getEntities() as $product) {
            $number = $this->numberResolver->numberOf($product);

            if ($number !== null && !isset($products[$number])) {
                $products[$number] = $product;
            }
        }

        return $products;
    }
}
