<?php declare(strict_types=1);

use Doctrine\DBAL\Connection;
use GuteVerpackung\SupplierConnector\Api\ConnectorActionController;
use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Command\ConnectorCommand;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\OrderImporter;
use GuteVerpackung\SupplierConnector\Order\OrderItemResolver;
use GuteVerpackung\SupplierConnector\Order\OrderLinkPersister;
use GuteVerpackung\SupplierConnector\Order\OrderPlacer;
use GuteVerpackung\SupplierConnector\ScheduledTask\FetchOrdersTask;
use GuteVerpackung\SupplierConnector\ScheduledTask\FetchOrdersTaskHandler;
use GuteVerpackung\SupplierConnector\ScheduledTask\SyncCatalogTask;
use GuteVerpackung\SupplierConnector\ScheduledTask\SyncCatalogTaskHandler;
use GuteVerpackung\SupplierConnector\Shipment\DocumentSubscriber;
use GuteVerpackung\SupplierConnector\Shipment\OutboxSender;
use GuteVerpackung\SupplierConnector\Shipment\ShipmentOutbox;
use GuteVerpackung\SupplierConnector\Shipment\ShipmentSubscriber;
use GuteVerpackung\SupplierConnector\Sync\CatalogProductLoader;
use GuteVerpackung\SupplierConnector\Sync\CatalogRowBuilder;
use GuteVerpackung\SupplierConnector\Sync\CatalogSync;
use GuteVerpackung\SupplierConnector\Sync\ProductNumberResolver;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Document\Service\DocumentGenerator;
use Shopware\Core\Content\ProductStream\Service\ProductStreamBuilder;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextPersister;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Explizit verdrahtet wie der Shopware-Core (ADR 2026-07-30): der
 * Container aendert sich nicht still mit einer Konstruktor-Signatur.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(ConnectorSettings::class)
        ->args([service(SystemConfigService::class)]);

    $services->set(ConnectorClient::class)
        ->args([
            service('http_client'),
            service(ConnectorSettings::class),
        ]);

    $services->set(ConnectorActionController::class)
        ->public()
        ->args([
            service(ConnectorClient::class),
            service(ConnectorSettings::class),
            service(CatalogSync::class),
            service(OrderImporter::class),
            service(OutboxSender::class),
        ]);

    $services->set(ConnectorCommand::class)
        ->args([
            service(ConnectorClient::class),
            service(CatalogSync::class),
            service(OrderImporter::class),
            service(OutboxSender::class),
        ])
        ->tag('console.command');

    $services->set(ProductNumberResolver::class)
        ->args([service(ConnectorSettings::class)]);

    $services->set(CatalogRowBuilder::class);

    $services->set(CatalogProductLoader::class)
        ->args([
            service('product.repository'),
            service(ProductStreamBuilder::class),
            service(ProductNumberResolver::class),
            service(ConnectorSettings::class),
        ]);

    $services->set(CatalogSync::class)
        ->args([
            service(CatalogProductLoader::class),
            service(CatalogRowBuilder::class),
            service(ConnectorClient::class),
            service(ConnectorSettings::class),
            service('logger'),
        ]);

    $services->set(OrderLinkPersister::class)
        ->args([service(Connection::class)]);

    $services->set(OrderItemResolver::class)
        ->args([
            service('product.repository'),
            service(ProductNumberResolver::class),
        ]);

    $services->set(OrderPlacer::class)
        ->args([
            service(ConnectorSettings::class),
            service(SalesChannelContextService::class),
            service(SalesChannelContextPersister::class),
            service(CartService::class),
            service(LineItemFactoryRegistry::class),
            service('customer_address.repository'),
            service('country.repository'),
            service('order.repository'),
            service('salutation.repository'),
        ]);

    $services->set(OrderImporter::class)
        ->args([
            service(ConnectorClient::class),
            service(ConnectorSettings::class),
            service(OrderItemResolver::class),
            service(OrderPlacer::class),
            service(OrderLinkPersister::class),
            service('order.repository'),
            service(Connection::class),
            service('logger'),
        ]);

    $services->set(ShipmentOutbox::class)
        ->args([service(Connection::class)]);

    $services->set(OutboxSender::class)
        ->args([
            service(ShipmentOutbox::class),
            service(ConnectorClient::class),
            service(Connection::class),
            service(DocumentGenerator::class),
        ]);

    $services->set(DocumentSubscriber::class)
        ->args([
            service(OrderLinkPersister::class),
            service(ShipmentOutbox::class),
            service(ConnectorSettings::class),
            service(Connection::class),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(ShipmentSubscriber::class)
        ->args([
            service(OrderLinkPersister::class),
            service(ShipmentOutbox::class),
            service(Connection::class),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(SyncCatalogTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(SyncCatalogTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service('logger'),
            service(CatalogSync::class),
            service(ConnectorSettings::class),
        ])
        ->tag('messenger.message_handler');

    $services->set(FetchOrdersTask::class)
        ->tag('shopware.scheduled.task');

    $services->set(FetchOrdersTaskHandler::class)
        ->args([
            service('scheduled_task.repository'),
            service('logger'),
            service(OrderImporter::class),
            service(OutboxSender::class),
            service(ConnectorSettings::class),
        ])
        ->tag('messenger.message_handler');
};
