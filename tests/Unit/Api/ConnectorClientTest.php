<?php declare(strict_types=1);

namespace GuteVerpackung\SupplierConnector\Tests\Unit\Api;

use GuteVerpackung\SupplierConnector\Api\ConnectorClient;
use GuteVerpackung\SupplierConnector\Api\ConnectorException;
use GuteVerpackung\SupplierConnector\Config\ConnectorSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Pins the wire format of the Gute Verpackung Connector API v1: method, URL,
 * headers and the exact JSON body of every call.
 *
 * @internal
 */
#[CoversClass(ConnectorClient::class)]
final class ConnectorClientTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, headers: list<string>, body: string}>
     */
    private array $requests = [];

    public function testInvoiceSendsTheFileRaw(): void
    {
        $this->client(['id' => 'x', 'state' => 'received'])->invoice('%PDF-1.7 test', 'RE-1001.pdf');

        static::assertSame('POST', $this->requests[0]['method']);
        static::assertSame('https://gv.example/api/gv-supplier/invoices', $this->requests[0]['url']);
        static::assertContains('X-File-Name: RE-1001.pdf', $this->requests[0]['headers']);
        static::assertContains('Authorization: Bearer gvp_test', $this->requests[0]['headers']);
        static::assertSame('%PDF-1.7 test', $this->requests[0]['body']);
        static::assertContains('User-Agent: ' . ConnectorClient::userAgent(), $this->requests[0]['headers']);
        static::assertMatchesRegularExpression('#^GvSupplierConnector/1\.5\.0 Shopware/#', ConnectorClient::userAgent());
    }

    public function testPingSendsTheBearerKey(): void
    {
        $ping = $this->client(['apiVersion' => 1, 'name' => 'Lieferant'])->ping();

        static::assertSame(['apiVersion' => 1, 'name' => 'Lieferant'], $ping);
        static::assertSame('GET', $this->requests[0]['method']);
        static::assertSame('https://gv.example/api/gv-supplier/ping', $this->requests[0]['url']);
        static::assertContains('Authorization: Bearer gvp_test', $this->requests[0]['headers']);
        static::assertContains('Accept: application/json', $this->requests[0]['headers']);
        static::assertSame('', $this->requests[0]['body']);
    }

    public function testPricesAreSentAsOneList(): void
    {
        $this->client()->pushPrices([['number' => 'A', 'quantity' => 1, 'price' => 9.0]], false);

        static::assertSame('POST', $this->requests[0]['method']);
        static::assertSame('https://gv.example/api/gv-supplier/prices', $this->requests[0]['url']);
        static::assertSame('{"prices":[{"number":"A","quantity":1,"price":9.0}]}', $this->requests[0]['body']);
    }

    public function testDryRunIsAQueryParameter(): void
    {
        $client = $this->client();
        $client->pushPrices([], true);
        $client->pushStock([], true);
        $client->pushMedia([], true);

        static::assertSame('https://gv.example/api/gv-supplier/prices?dryRun=1', $this->requests[0]['url']);
        static::assertSame('https://gv.example/api/gv-supplier/stock?dryRun=1', $this->requests[1]['url']);
        static::assertSame('https://gv.example/api/gv-supplier/media?dryRun=1', $this->requests[2]['url']);
    }

    public function testStockCarriesTheMaximumPurchaseEvenWhenUnset(): void
    {
        $this->client()->pushStock([
            ['number' => 'A', 'stock' => 5, 'maxPurchase' => 500],
            ['number' => 'B', 'stock' => 0, 'maxPurchase' => null],
        ], false);

        static::assertSame('https://gv.example/api/gv-supplier/stock', $this->requests[0]['url']);
        static::assertSame(
            '{"stock":[{"number":"A","stock":5,"maxPurchase":500},{"number":"B","stock":0,"maxPurchase":null}]}',
            $this->requests[0]['body'],
        );
    }

    public function testMediaListsImagesPerNumber(): void
    {
        $this->client()->pushMedia([
            ['number' => 'A', 'images' => [['url' => 'https://shop.example/a.jpg', 'alt' => null, 'checksum' => 'abc']]],
        ], false);

        static::assertSame('https://gv.example/api/gv-supplier/media', $this->requests[0]['url']);
        static::assertSame(
            '{"media":[{"number":"A","images":[{"url":"https:\/\/shop.example\/a.jpg","alt":null,"checksum":"abc"}]}]}',
            $this->requests[0]['body'],
        );
    }

    public function testOrdersAreUnwrapped(): void
    {
        $orders = $this->client(['orders' => [['id' => 'r1']]])->orders();

        static::assertSame([['id' => 'r1']], $orders);
        static::assertSame('GET', $this->requests[0]['method']);
        static::assertSame('https://gv.example/api/gv-supplier/orders', $this->requests[0]['url']);
    }

    public function testOrdersWithoutListAreEmpty(): void
    {
        static::assertSame([], $this->client([])->orders());
        static::assertSame([], $this->client(['orders' => 'kaputt'])->orders());
    }

    public function testMalformedOrderEntriesAreSkipped(): void
    {
        static::assertSame([['id' => 'r1']], $this->client(['orders' => ['kaputt', ['id' => 'r1']]])->orders());
    }

    public function testOrderActionsEncodeTheRemoteId(): void
    {
        $client = $this->client();
        $client->accept('a/b', '10001');
        $client->reject('r1', 'Artikel fehlt');
        $client->shipment('r1', ['trackingCodes' => ['T1'], 'carrier' => 'DHL', 'shippedAt' => '2026-12-01T10:00:00+01:00']);

        static::assertSame('https://gv.example/api/gv-supplier/orders/a%2Fb/accept', $this->requests[0]['url']);
        static::assertSame('{"reference":"10001"}', $this->requests[0]['body']);
        static::assertSame('https://gv.example/api/gv-supplier/orders/r1/reject', $this->requests[1]['url']);
        static::assertSame('{"reason":"Artikel fehlt"}', $this->requests[1]['body']);
        static::assertSame('https://gv.example/api/gv-supplier/orders/r1/shipment', $this->requests[2]['url']);
        static::assertSame('{"trackingCodes":["T1"],"carrier":"DHL","shippedAt":"2026-12-01T10:00:00+01:00"}', $this->requests[2]['body']);
        static::assertSame(['POST', 'POST', 'POST'], array_column($this->requests, 'method'));
    }

    public function testTheMessageOfAFailedCallComesFromGuteVerpackung(): void
    {
        $this->expectException(ConnectorException::class);
        $this->expectExceptionMessage('Schlüssel ungültig');

        $this->client(['error' => 'Schlüssel ungültig'], 401)->ping();
    }

    public function testAFailedCallWithoutMessageNamesTheStatus(): void
    {
        $this->expectException(ConnectorException::class);
        $this->expectExceptionMessage('Antwort 500');

        $this->client('<html>', 500)->ping();
    }

    public function testAnUnreachableServerIsAConnectorError(): void
    {
        $client = new ConnectorClient(
            new MockHttpClient(static fn () => throw new TransportException('timeout')),
            $this->settings(),
        );

        $this->expectException(ConnectorException::class);
        $this->expectExceptionMessage('Gute Verpackung nicht erreichbar: timeout');

        $client->ping();
    }

    public function testNothingIsSentWithoutKey(): void
    {
        $this->expectException(ConnectorException::class);

        try {
            $this->client([], 200, ['apiKey' => '  '])->ping();
        } finally {
            static::assertSame([], $this->requests);
        }
    }

    public function testNothingIsSentToAForbiddenEndpoint(): void
    {
        $this->expectException(ConnectorException::class);
        $this->expectExceptionMessage('http://gv.example');

        try {
            $this->client([], 200, ['endpoint' => 'http://gv.example/'])->ping();
        } finally {
            static::assertSame([], $this->requests);
        }
    }

    #[DataProvider('endpoints')]
    public function testTheKeyNeverTravelsUnencryptedOverTheOpenNet(string $url, bool $allowed): void
    {
        static::assertSame($allowed, ConnectorClient::isAllowedEndpoint($url));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function endpoints(): iterable
    {
        yield 'https' => ['https://www.gute-verpackung.de', true];
        yield 'http to localhost' => ['http://localhost:8000', true];
        yield 'http to loopback' => ['http://127.0.0.1:8000', true];
        yield 'http to a dot-less docker host' => ['http://gv-dev-http:8000', true];
        yield 'http over the open net' => ['http://www.gute-verpackung.de', false];
        yield 'other scheme' => ['ftp://localhost', false];
        yield 'no url' => ['not a url', false];
    }

    /**
     * @param array<string, mixed>|string $response
     * @param array<string, mixed> $config
     */
    private function client(array|string $response = [], int $status = 200, array $config = []): ConnectorClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($response, $status): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options['headers'],
                'body' => (string) ($options['body'] ?? ''),
            ];

            return new MockResponse(\is_string($response) ? $response : json_encode($response, \JSON_THROW_ON_ERROR), ['http_code' => $status]);
        });

        return new ConnectorClient($http, $this->settings($config));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function settings(array $config = []): ConnectorSettings
    {
        $values = [];

        foreach ($config + ['endpoint' => 'https://gv.example/', 'apiKey' => 'gvp_test'] as $key => $value) {
            $values['GvSupplierConnector.config.' . $key] = $value;
        }

        return new ConnectorSettings(new StaticSystemConfigService($values));
    }
}
