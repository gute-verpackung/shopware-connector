<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Api;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ein Aufruf bei Gute Verpackung ist gescheitert oder gar nicht erst
 * moeglich. Die Meldung ist so formuliert, dass sie im Admin des
 * Lieferanten stehen kann.
 *
 * Meldungen werden fertig formatiert und ohne Platzhalter-Parameter
 * uebergeben: sie enthalten Texte von Gute Verpackung oder aus der
 * Konfiguration, die Shopware sonst als Regex-Ersetzung auswerten wuerde.
 */
final class ConnectorException extends HttpException
{
    public const MISSING_API_KEY = 'GV_CONNECTOR__MISSING_API_KEY';
    public const ENDPOINT_NOT_ALLOWED = 'GV_CONNECTOR__ENDPOINT_NOT_ALLOWED';
    public const NO_PRODUCT_STREAM = 'GV_CONNECTOR__NO_PRODUCT_STREAM';
    public const UNREACHABLE = 'GV_CONNECTOR__UNREACHABLE';
    public const REQUEST_FAILED = 'GV_CONNECTOR__REQUEST_FAILED';
    public const DOCUMENT_UNAVAILABLE = 'GV_CONNECTOR__DOCUMENT_UNAVAILABLE';

    public static function missingApiKey(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::MISSING_API_KEY, 'Kein Schluessel eingetragen.');
    }

    public static function endpointNotAllowed(string $endpoint): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            self::ENDPOINT_NOT_ALLOWED,
            \sprintf('Adresse "%s" ist nicht erlaubt - bitte https verwenden.', $endpoint),
        );
    }

    public static function noProductStream(): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::NO_PRODUCT_STREAM, 'Keine Produktgruppe gewaehlt.');
    }

    public static function unreachable(\Throwable $previous): self
    {
        return new self(
            Response::HTTP_BAD_GATEWAY,
            self::UNREACHABLE,
            'Gute Verpackung nicht erreichbar: ' . $previous->getMessage(),
            [],
            $previous,
        );
    }

    public static function requestFailed(int $status, ?string $remoteMessage): self
    {
        return new self(
            Response::HTTP_BAD_GATEWAY,
            self::REQUEST_FAILED,
            $remoteMessage ?? \sprintf('Antwort %d', $status),
        );
    }

    public static function documentUnavailable(string $documentId, string $reason): self
    {
        return new self(Response::HTTP_BAD_REQUEST, self::DOCUMENT_UNAVAILABLE, \sprintf('Beleg %s nicht lesbar: %s', $documentId, $reason));
    }
}
