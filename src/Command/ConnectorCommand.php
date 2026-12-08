<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Command;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Api\ConnectorException;
use GuteVerpackung\SupplierConnector\Order\OrderImporter;
use GuteVerpackung\SupplierConnector\RunState;
use GuteVerpackung\SupplierConnector\Shipment\OutboxSender;
use GuteVerpackung\SupplierConnector\Sync\CatalogSync;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fuer Einrichtung und Support: dasselbe wie die Knoepfe im Admin, mit der
 * vollstaendigen Antwort von Gute Verpackung.
 */
#[AsCommand(name: 'gv-connector:run', description: 'Gute Verpackung: test | sync | fetch')]
final class ConnectorCommand extends Command
{
    public function __construct(
        private readonly ConnectorClient $client,
        private readonly CatalogSync $catalogSync,
        private readonly OrderImporter $orderImporter,
        private readonly OutboxSender $outboxSender,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('action', InputArgument::REQUIRED, 'test, sync oder fetch');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Bei sync: nur pruefen, nichts schreiben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $context = Context::createCLIContext();

        $result = match ($input->getArgument('action')) {
            'test' => $this->test(),
            'sync' => $this->catalogSync->sync((bool) $input->getOption('dry-run'), $context),
            'fetch' => $this->orderImporter->import($context) + ['outbox' => $this->outboxSender->send()],
            default => null,
        };

        if ($result === null) {
            $io->error('Unbekannte Aktion - test, sync oder fetch.');

            return self::INVALID;
        }

        $io->writeln((string) json_encode($result, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return ($result['state'] ?? null) === RunState::Failed->value ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function test(): array
    {
        try {
            return ['state' => RunState::Ok->value] + $this->client->ping();
        } catch (ConnectorException $exception) {
            return ['state' => RunState::Failed->value, 'error' => $exception->getMessage()];
        }
    }
}
