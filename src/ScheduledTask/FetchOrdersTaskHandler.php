<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\ScheduledTask;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Order\OrderImporter;
use GuteVerpackung\SupplierConnector\Shipment\OutboxSender;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Holt Bestellungen ab und schickt vorgemerkte Versandmeldungen.
 */
#[AsMessageHandler(handles: FetchOrdersTask::class)]
final class FetchOrdersTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly OrderImporter $orderImporter,
        private readonly OutboxSender $outboxSender,
        private readonly ConnectorSettings $settings,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        if ($this->settings->apiKey() === null) {
            return;
        }

        $this->orderImporter->import(Context::createCLIContext());

        // Auch bei abgeschalteter Uebernahme: Bestellungen, die schon hier
        // sind, sollen ihren Versand noch melden.
        $this->outboxSender->send();
    }
}
