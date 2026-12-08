<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Sync;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Api\ConnectorException;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use GuteVerpackung\SupplierConnector\Config\StockMode;
use GuteVerpackung\SupplierConnector\RunState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;

/**
 * Schickt Preise, Bestand und auf Wunsch Bilder der gewaehlten
 * Produktgruppe an Gute Verpackung.
 *
 * Immer die ganze Liste: Gute Verpackung ueberspringt, was sich nicht
 * geaendert hat, und eine Teilliste loescht dort nichts.
 */
final readonly class CatalogSync
{
    private const MAX_REPORTED_SKIPS = 50;

    public function __construct(
        private CatalogProductLoader $productLoader,
        private CatalogRowBuilder $rowBuilder,
        private ConnectorClient $client,
        private ConnectorSettings $settings,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed> Ergebnis, wie es im Admin angezeigt wird
     */
    public function sync(bool $dryRun, Context $context): array
    {
        $status = ['at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'dryRun' => $dryRun];

        try {
            $productStreamId = $this->settings->productStreamId() ?? throw ConnectorException::noProductStream();
            $stockMode = $this->settings->stockMode();

            $rows = $this->rowBuilder->build(
                $this->productLoader->load($productStreamId, $context),
                $this->settings->discountPercent(),
                $stockMode,
                $this->settings->stockFlagValue(),
            );

            $status['products'] = $rows->productCount();
            $status['skipped'] = \array_slice($rows->skipped, 0, self::MAX_REPORTED_SKIPS);
            $status['prices'] = $this->client->pushPrices($rows->prices, $dryRun);

            if ($stockMode !== StockMode::Off) {
                $status['stock'] = $this->client->pushStock($rows->stock, $dryRun);
            }

            if ($this->settings->mediaEnabled()) {
                $status['media'] = $this->client->pushMedia($rows->media, $dryRun);
            }

            $status['state'] = RunState::Ok->value;
        } catch (ConnectorException $exception) {
            $status['state'] = RunState::Failed->value;
            $status['error'] = $exception->getMessage();

            $this->logger->error('Abgleich mit Gute Verpackung fehlgeschlagen', ['error' => $exception->getMessage()]);
        }

        $this->settings->saveLastSync($status);

        return $status;
    }
}
