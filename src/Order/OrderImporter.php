<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Order;

use Doctrine\DBAL\Connection;
use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Api\ConnectorException;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\Exception\OrderRejectedException;
use GuteVerpackung\SupplierConnector\Order\Remote\RemoteOrder;
use GuteVerpackung\SupplierConnector\RunState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

/**
 * Holt die Dropshipping-Bestellungen von Gute Verpackung ab und legt sie an.
 *
 * Verknuepfung, Bestellung und ihre Nummer entstehen in einer Transaktion.
 * Ging danach nur die Annahme verloren, schickt der naechste Lauf sie
 * erneut - ohne neue Bestellung.
 *
 * @phpstan-type ImportStatus array{
 *     at: string,
 *     created: list<array{remote: string, order: string}>,
 *     rejected: list<array{remote: string, reason: string}>,
 *     errors: list<string>,
 *     state?: string,
 *     fetched?: int,
 * }
 */
final readonly class OrderImporter
{
    public const CUSTOM_FIELD_DROPSHIPPING = 'gvc_dropshipping';
    public const CUSTOM_FIELD_REMOTE_ORDER_NUMBER = 'gvc_remote_order_number';

    /**
     * Abweichung, ab der ein Preis im internen Kommentar vermerkt wird.
     */
    private const PRICE_TOLERANCE = 0.01;

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private ConnectorClient $client,
        private ConnectorSettings $settings,
        private OrderItemResolver $itemResolver,
        private OrderPlacer $placer,
        private OrderLinkPersister $links,
        private EntityRepository $orderRepository,
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return ImportStatus Ergebnis, wie es im Admin angezeigt wird
     */
    public function import(Context $context): array
    {
        $status = ['at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'created' => [], 'rejected' => [], 'errors' => []];

        if (!$this->settings->ordersEnabled()) {
            return $status + ['state' => RunState::Disabled->value];
        }

        try {
            $remoteOrders = $this->client->orders();
        } catch (ConnectorException $exception) {
            $status['errors'][] = $exception->getMessage();
            $status['state'] = RunState::Failed->value;
            $this->settings->saveLastFetch($status);

            return $status;
        }

        foreach ($remoteOrders as $data) {
            $order = RemoteOrder::fromArray($data);

            if ($order->id === '') {
                continue;
            }

            try {
                $existingNumber = $this->links->orderNumberFor($order->id);
                $orderNumber = $existingNumber ?? $this->create($order, $context);

                $this->client->accept($order->id, $orderNumber);
                $this->links->markAccepted($order->id);

                if ($existingNumber === null) {
                    $status['created'][] = ['remote' => $order->label(), 'order' => $orderNumber];
                }
            } catch (OrderRejectedException $exception) {
                $reason = $exception->getMessage();
                $deliveryError = $this->reject($order, $reason);

                if ($deliveryError === null) {
                    $status['rejected'][] = ['remote' => $order->id, 'reason' => $reason];
                } else {
                    $status['errors'][] = $deliveryError;
                }
            } catch (ConnectorException $exception) {
                // Die Annahme kam nicht an. Die Bestellung steht, der naechste
                // Lauf wiederholt nur die Annahme.
                $status['errors'][] = \sprintf('%s: %s', $order->label(), $exception->getMessage());
            } catch (\Throwable $exception) {
                $this->logger->error('Bestellung von Gute Verpackung nicht angelegt', ['remoteOrderId' => $order->id, 'error' => $exception->getMessage()]);
                $status['errors'][] = \sprintf('%s: %s', $order->label(), $exception->getMessage());
            }
        }

        $status['state'] = ($status['errors'] === [] ? RunState::Ok : RunState::Warning)->value;
        $status['fetched'] = \count($remoteOrders);
        $this->settings->saveLastFetch($status);

        return $status;
    }

    private function create(RemoteOrder $order, Context $context): string
    {
        $items = $this->itemResolver->resolve($order, $context);

        return $this->connection->transactional(function () use ($order, $items, $context): string {
            $this->links->claim($order->id, $order->orderNumber);
            $placed = $this->placer->place($order, $items, $context);
            $this->links->attach($order->id, $placed->orderId, $placed->orderNumber);
            $this->annotate($placed, $order, $items, $context);

            return $placed->orderNumber;
        });
    }

    /**
     * Kennzeichnet die Bestellung als Dropshipping und vermerkt Preise, die
     * nicht zu dem passen, womit Gute Verpackung rechnet.
     *
     * @param list<ResolvedOrderItem> $items
     */
    private function annotate(PlacedOrder $placed, RemoteOrder $order, array $items, Context $context): void
    {
        $notes = [\sprintf('Dropshipping fuer Gute Verpackung, deren Bestellnummer %s. Lieferung direkt an den Endkunden.', $order->orderNumber ?? '?')];

        foreach ($items as $resolved) {
            $expected = $resolved->item->expectedUnitPrice;
            $actual = $placed->unitPrices[$resolved->productId] ?? null;

            if ($expected !== null && $actual !== null && abs($actual - $expected) > self::PRICE_TOLERANCE) {
                $notes[] = \sprintf(
                    'Preis %s: Gute Verpackung rechnet mit %s, im Shop %s je Stueck.',
                    $resolved->item->supplierProductNumber,
                    number_format($expected, 2, ',', '.'),
                    number_format($actual, 2, ',', '.'),
                );
            }
        }

        $this->orderRepository->update([[
            'id' => $placed->orderId,
            'internalComment' => implode("\n", $notes),
            'customFields' => [
                self::CUSTOM_FIELD_DROPSHIPPING => true,
                self::CUSTOM_FIELD_REMOTE_ORDER_NUMBER => $order->orderNumber,
            ],
        ]], $context);
    }

    /**
     * @return string|null Fehler, falls die Ablehnung Gute Verpackung nicht erreicht hat
     */
    private function reject(RemoteOrder $order, string $reason): ?string
    {
        try {
            $this->client->reject($order->id, $reason);
        } catch (ConnectorException $exception) {
            return \sprintf('Ablehnung nicht zugestellt: %s', $exception->getMessage());
        }

        return null;
    }
}
