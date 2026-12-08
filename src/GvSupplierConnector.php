<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

class GvSupplierConnector extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        // Die Verknuepfungen sind die Gedaechtnisstuetze gegen doppelte
        // Bestellungen. Nur wer die Daten ausdruecklich loescht, verliert sie.
        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = $this->container?->get(Connection::class);
        \assert($connection instanceof Connection);

        $connection->executeStatement('DROP TABLE IF EXISTS `gvc_outbox`');
        $connection->executeStatement('DROP TABLE IF EXISTS `gvc_order_link`');
    }
}
