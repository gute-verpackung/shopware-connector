<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Api;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\OrderImporter;
use GuteVerpackung\SupplierConnector\Shipment\OutboxSender;
use GuteVerpackung\SupplierConnector\Sync\CatalogSync;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Knoepfe auf der Konfigurationsseite (Komponente gv-connector-status).
 * Gerechnet wird mit der gespeicherten Konfiguration.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID], PlatformRequest::ATTRIBUTE_ACL => ['system.plugin_maintain']])]
final readonly class ConnectorActionController
{
    public function __construct(
        private ConnectorClient $client,
        private ConnectorSettings $settings,
        private CatalogSync $catalogSync,
        private OrderImporter $orderImporter,
        private OutboxSender $outboxSender,
    ) {
    }

    #[Route(path: '/api/_action/gv-connector/status', name: 'api.action.gv_connector.status', methods: [Request::METHOD_GET])]
    public function status(): JsonResponse
    {
        return new JsonResponse([
            'lastSync' => $this->settings->lastSync(),
            'lastFetch' => $this->settings->lastFetch(),
        ]);
    }

    #[Route(path: '/api/_action/gv-connector/test', name: 'api.action.gv_connector.test', methods: [Request::METHOD_POST])]
    public function test(): JsonResponse
    {
        try {
            $ping = $this->client->ping();
        } catch (ConnectorException $exception) {
            return new JsonResponse(['ok' => false, 'error' => $exception->getMessage()]);
        }

        return new JsonResponse([
            'ok' => true,
            'ping' => $ping,
            // Eine neuere Schnittstelle bei Gute Verpackung ist kein Fehler,
            // aber ein Hinweis, das Plugin zu aktualisieren.
            'outdated' => (int) ($ping['apiVersion'] ?? 0) > ConnectorClient::API_VERSION,
        ]);
    }

    #[Route(path: '/api/_action/gv-connector/sync', name: 'api.action.gv_connector.sync', methods: [Request::METHOD_POST])]
    public function sync(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse($this->catalogSync->sync($request->request->getBoolean('dryRun'), $context));
    }

    #[Route(path: '/api/_action/gv-connector/fetch', name: 'api.action.gv_connector.fetch', methods: [Request::METHOD_POST])]
    public function fetch(Context $context): JsonResponse
    {
        return new JsonResponse($this->orderImporter->import($context) + ['outbox' => $this->outboxSender->send()]);
    }
}
