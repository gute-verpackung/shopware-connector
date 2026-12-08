<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector;

/**
 * Ergebnis eines Abgleichs oder Abrufs, wie es im Admin angezeigt wird.
 */
enum RunState: string
{
    case Ok = 'ok';
    /**
     * Lauf beendet, aber einzelne Bestellungen hatten Fehler.
     */
    case Warning = 'warning';
    case Failed = 'failed';
    case Disabled = 'disabled';
}
