<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Api;

use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client fuer die Lieferanten-Schnittstelle von Gute Verpackung (API v1).
 *
 * Jede Antwort ausser 2xx wird zur ConnectorException mit der Meldung, die
 * Gute Verpackung mitschickt - die ist fuer Menschen geschrieben.
 *
 * @phpstan-type PriceRow array{number: string, quantity: int, price: float}
 * @phpstan-type StockRow array{number: string, stock: int, maxPurchase: ?int}
 * @phpstan-type Image array{url: string, alt: ?string, checksum: ?string}
 * @phpstan-type MediaRow array{number: string, images: list<Image>}
 * @phpstan-type Shipment array{trackingCodes: list<string>, carrier: ?string, shippedAt: ?string}
 */
final readonly class ConnectorClient
{
    /**
     * Muss zu API_VERSION auf der Gegenseite passen.
     */
    public const API_VERSION = 1;

    /**
     * Steht im User-Agent, damit Gute Verpackung sieht, welche Plugin-Version anruft (Hinweis "Plugin aktualisieren").
     */
    public const VERSION = '1.5.0';

    private const BASE_PATH = '/api/gv-supplier';

    private const TIMEOUT_SECONDS = 60;

    public function __construct(
        private HttpClientInterface $httpClient,
        private ConnectorSettings $settings,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->request(Request::METHOD_GET, '/ping');
    }

    /**
     * @param list<PriceRow> $rows
     *
     * @return array<string, mixed>
     */
    public function pushPrices(array $rows, bool $dryRun): array
    {
        return $this->push('prices', $rows, $dryRun);
    }

    /**
     * @param list<StockRow> $rows
     *
     * @return array<string, mixed>
     */
    public function pushStock(array $rows, bool $dryRun): array
    {
        return $this->push('stock', $rows, $dryRun);
    }

    /**
     * @param list<MediaRow> $rows
     *
     * @return array<string, mixed>
     */
    public function pushMedia(array $rows, bool $dryRun): array
    {
        return $this->push('media', $rows, $dryRun);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function orders(): array
    {
        $orders = $this->request(Request::METHOD_GET, '/orders')['orders'] ?? [];

        return \is_array($orders) ? array_values(array_filter($orders, \is_array(...))) : [];
    }

    public function accept(string $remoteOrderId, string $reference): void
    {
        $this->request(Request::METHOD_POST, $this->orderPath($remoteOrderId, 'accept'), ['reference' => $reference]);
    }

    public function reject(string $remoteOrderId, string $reason): void
    {
        $this->request(Request::METHOD_POST, $this->orderPath($remoteOrderId, 'reject'), ['reason' => $reason]);
    }

    /**
     * @param Shipment $shipment
     */
    public function shipment(string $remoteOrderId, array $shipment): void
    {
        $this->request(Request::METHOD_POST, $this->orderPath($remoteOrderId, 'shipment'), $shipment);
    }

    /**
     * Unverschluesselt nur zu localhost oder einem Rechnernamen ohne Punkt
     * (Docker, Testumgebung). Der Schluessel steht im Kopf jeder Anfrage;
     * ueber http im offenen Netz koennte ihn jeder mitlesen.
     */
    public static function isAllowedEndpoint(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($host === '') {
            return false;
        }

        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && ($host === 'localhost' || $host === '127.0.0.1' || !str_contains($host, '.'));
    }

    /**
     * Rechnung oder Gutschrift als Datei (PDF oder XML); Gute Verpackung liest E-Rechnungen selbst aus.
     *
     * @return array<string, mixed>
     */
    public function invoice(string $content, string $fileName): array
    {
        return $this->request(Request::METHOD_POST, '/invoices', null, ['body' => $content, 'headers' => ['X-File-Name' => $fileName]]);
    }

    public static function userAgent(): string
    {
        $shopware = class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('shopware/core')
            ? (string) \Composer\InstalledVersions::getPrettyVersion('shopware/core') : 'unknown';

        return 'GvSupplierConnector/' . self::VERSION . ' Shopware/' . ltrim($shopware, 'v');
    }

    /**
     * Die Gegenseite bekommt immer die ganze Liste in einem Aufruf.
     *
     * @param list<PriceRow>|list<StockRow>|list<MediaRow> $rows
     *
     * @return array<string, mixed>
     */
    private function push(string $resource, array $rows, bool $dryRun): array
    {
        return $this->request(Request::METHOD_POST, '/' . $resource . ($dryRun ? '?dryRun=1' : ''), [$resource => $rows]);
    }

    private function orderPath(string $remoteOrderId, string $action): string
    {
        return '/orders/' . rawurlencode($remoteOrderId) . '/' . $action;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array{body?: string, headers?: array<string, string>} $raw
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null, array $raw = []): array
    {
        $apiKey = $this->settings->apiKey();
        $endpoint = $this->settings->endpoint();

        if ($apiKey === null) {
            throw ConnectorException::missingApiKey();
        }

        if (!self::isAllowedEndpoint($endpoint)) {
            throw ConnectorException::endpointNotAllowed($endpoint);
        }

        $options = [
            'headers' => ['Authorization' => 'Bearer ' . $apiKey, 'Accept' => 'application/json', 'User-Agent' => self::userAgent()],
            'timeout' => self::TIMEOUT_SECONDS,
        ];

        if ($body !== null) {
            $options['json'] = $body;
        }

        // Datei statt JSON: Rohdaten mit eigenen Kopfzeilen
        if (isset($raw['body'])) {
            $options['body'] = $raw['body'];
            $options['headers'] += $raw['headers'] ?? [];
        }

        try {
            $response = $this->httpClient->request($method, $endpoint . self::BASE_PATH . $path, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            throw ConnectorException::unreachable($exception);
        }

        $data = json_decode($content, true);

        if ($status < 200 || $status >= 300) {
            $message = \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : null;

            throw ConnectorException::requestFailed($status, $message);
        }

        return \is_array($data) ? $data : [];
    }
}
