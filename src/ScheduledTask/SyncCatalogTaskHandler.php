<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\ScheduledTask;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Sync\CatalogSync;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: SyncCatalogTask::class)]
final class SyncCatalogTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly CatalogSync $catalogSync,
        private readonly ConnectorSettings $settings,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        // Nur installiert, noch nicht eingerichtet.
        if ($this->settings->apiKey() === null || $this->settings->productStreamId() === null) {
            return;
        }

        $this->catalogSync->sync(false, Context::createCLIContext());
    }
}
