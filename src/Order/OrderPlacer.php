<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\Exception\OrderRejectedException;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteDeliveryAddress;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrder;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressCollection;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\Country\CountryCollection;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextPersister;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextServiceInterface;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextServiceParameters;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\Salutation\SalutationCollection;
use Shopware\Core\System\Salutation\SalutationDefinition;

/**
 * Legt eine Bestellung von Gute Verpackung als echte Bestellung in diesem
 * Shop an - ueber den Warenkorb, damit Preise, Rabatte, Steuern und
 * Versandkosten des Kundenkontos gelten, als haette Gute Verpackung selbst
 * bestellt.
 */
final readonly class OrderPlacer
{
    /**
     * @param SalesChannelContextServiceInterface $salesChannelContextService Interface, weil B2B ihn dekoriert
     * @param EntityRepository<CustomerAddressCollection> $customerAddressRepository
     * @param EntityRepository<CountryCollection> $countryRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<SalutationCollection> $salutationRepository
     */
    public function __construct(
        private ConnectorSettings $settings,
        private SalesChannelContextServiceInterface $salesChannelContextService,
        private SalesChannelContextPersister $salesChannelContextPersister,
        private CartService $cartService,
        private LineItemFactoryRegistry $lineItemFactory,
        private EntityRepository $customerAddressRepository,
        private EntityRepository $countryRepository,
        private EntityRepository $orderRepository,
        private EntityRepository $salutationRepository,
    ) {
    }

    /**
     * @param list<ResolvedOrderItem> $items
     *
     * @throws OrderRejectedException wenn die Bestellung hier nicht angelegt werden kann
     * @throws OrderException wenn Verkaufskanal oder Kunde nicht konfiguriert sind
     */
    public function place(RemoteOrder $order, array $items, Context $context): PlacedOrder
    {
        $salesChannelId = $this->settings->orderSalesChannelId();
        $customerId = $this->settings->orderCustomerId();

        if ($salesChannelId === null || $customerId === null) {
            throw OrderException::incompleteConfiguration();
        }

        $quantities = [];
        $numbers = [];

        foreach ($items as $resolved) {
            $quantities[$resolved->productId] = ($quantities[$resolved->productId] ?? 0) + $resolved->item->quantity;
            $numbers[$resolved->productId] = $resolved->item->supplierProductNumber;
        }

        $addressId = $this->createDeliveryAddress($customerId, $order->deliveryAddress, $context);
        $token = Uuid::randomHex();

        try {
            $this->salesChannelContextPersister->save($token, array_filter([
                'customerId' => $customerId,
                'shippingAddressId' => $addressId,
                'paymentMethodId' => $this->settings->orderPaymentMethodId(),
                'shippingMethodId' => $this->settings->orderShippingMethodId(),
            ]), $salesChannelId, $customerId);

            $salesChannelContext = $this->salesChannelContextService->get(
                new SalesChannelContextServiceParameters($salesChannelId, $token, null, null, null, $context, $customerId),
            );

            $cart = $this->fillCart($token, $quantities, $numbers, $salesChannelContext);
            $unitPrices = $this->netUnitPrices($cart, $salesChannelContext);
            $orderId = $this->cartService->order($cart, $salesChannelContext, new RequestDataBag());
        } finally {
            // Die Bestellung hat ihre eigene Kopie der Adresse. Im Kundenkonto
            // soll die Anschrift des Endkunden nicht liegen bleiben, und der
            // Warenkorb-Kontext wird nicht mehr gebraucht.
            $this->customerAddressRepository->delete([['id' => $addressId]], $context);
            $this->salesChannelContextPersister->delete($token, $salesChannelId, $customerId);
        }

        $orderNumber = $this->orderRepository->search(new Criteria([$orderId]), $context)->getEntities()->first()?->getOrderNumber();

        return new PlacedOrder($orderId, (string) $orderNumber, $unitPrices);
    }

    /**
     * @param array<string, int> $quantities Produkt-ID => Menge
     * @param array<string, string> $numbers Produkt-ID => Artikelnummer, fuer Meldungen
     */
    private function fillCart(string $token, array $quantities, array $numbers, SalesChannelContext $salesChannelContext): Cart
    {
        $lineItems = [];

        foreach ($quantities as $productId => $quantity) {
            $lineItems[] = $this->lineItemFactory->create(
                // Positions-ID = Produkt-ID, damit sie sich unten wiederfinden laesst.
                ['id' => $productId, 'type' => LineItem::PRODUCT_LINE_ITEM_TYPE, 'referencedId' => $productId, 'quantity' => $quantity],
                $salesChannelContext,
            );
        }

        $cart = $this->cartService->add($this->cartService->createNew($token), $lineItems, $salesChannelContext);

        // Ein Artikel, den der Warenkorb verwirft (ausverkauft, nicht im
        // Verkaufskanal), darf nicht still aus der Bestellung fallen.
        foreach ($quantities as $productId => $quantity) {
            if ($cart->getLineItems()->get($productId)?->getQuantity() !== $quantity) {
                throw OrderException::notOrderable($numbers[$productId] ?? $productId, $this->cartErrors($cart));
            }
        }

        return $cart;
    }

    /**
     * Netto je Stueck, egal ob die Kundengruppe brutto oder netto sieht:
     * Gute Verpackung rechnet mit Nettopreisen.
     *
     * @return array<string, float> Produkt-ID => Stueckpreis
     */
    private function netUnitPrices(Cart $cart, SalesChannelContext $salesChannelContext): array
    {
        $unitPrices = [];

        foreach ($cart->getLineItems() as $lineItem) {
            $price = $lineItem->getPrice();

            if ($price === null || $lineItem->getQuantity() < 1) {
                continue;
            }

            $total = $price->getTotalPrice();

            if ($salesChannelContext->getTaxState() === CartPrice::TAX_STATE_GROSS) {
                $total -= $price->getCalculatedTaxes()->getAmount();
            }

            $unitPrices[(string) $lineItem->getReferencedId()] = round($total / $lineItem->getQuantity(), 4);
        }

        return $unitPrices;
    }

    private function createDeliveryAddress(string $customerId, RemoteDeliveryAddress $address, Context $context): string
    {
        $countryId = $address->countryIso === '' ? null : $this->countryRepository->searchIds(
            (new Criteria())->addFilter(new EqualsFilter('iso', $address->countryIso))->setLimit(1),
            $context,
        )->firstId();

        if ($countryId === null) {
            throw OrderException::unknownCountry($address->countryIso);
        }

        $id = Uuid::randomHex();

        $this->customerAddressRepository->create([[
            'id' => $id,
            'customerId' => $customerId,
            'countryId' => $countryId,
            'salutationId' => $this->salutationId($context),
            'company' => $address->company,
            'firstName' => $address->firstName !== '' ? $address->firstName : '-',
            'lastName' => $address->lastName !== '' ? $address->lastName : '-',
            'street' => $address->street,
            'additionalAddressLine1' => $address->additional,
            'zipcode' => $address->zipcode,
            'city' => $address->city,
            'phoneNumber' => $address->phone,
        ]], $context);

        return $id;
    }

    /**
     * Gute Verpackung schickt keine Anrede mit; manche Shopware-Versionen
     * verlangen aber eine an der Adresse. "Keine Angabe", sonst die erste.
     */
    private function salutationId(Context $context): ?string
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('salutationKey', SalutationDefinition::NOT_SPECIFIED))->setLimit(1);

        return $this->salutationRepository->searchIds($criteria, $context)->firstId()
            ?? $this->salutationRepository->searchIds((new Criteria())->setLimit(1), $context)->firstId();
    }

    private function cartErrors(Cart $cart): string
    {
        $messages = [];

        foreach ($cart->getErrors() as $error) {
            $messages[] = $error->getMessageKey();
        }

        return $messages === [] ? 'ohne Grund aus dem Warenkorb' : implode(', ', array_unique($messages));
    }
}
