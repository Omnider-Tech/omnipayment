<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Http;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\Http\HttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class HttpClientTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testDefaultClientEnablesTlsVerificationAndDisablesHttpErrors(): void
    {
        $client = new HttpClient();
        $guzzle = $this->guzzleOf($client);

        $verify = $guzzle->getConfig('verify');
        $this->assertTrue($verify);
        $this->assertFalse((bool) $guzzle->getConfig('http_errors'));
        $this->assertSame(30.0, (float) $guzzle->getConfig('timeout'));
    }

    public function testCustomTimeoutIsAppliedToOwnedClient(): void
    {
        $client = new HttpClient(['timeout' => 5.5]);
        $this->assertSame(5.5, (float) $this->guzzleOf($client)->getConfig('timeout'));
    }

    public function testPostReturnsSuccessfulBodyAndSendsUserAgent(): void
    {
        $client = $this->client([
            new Response(200, [], '{"ok":true}'),
        ]);

        $this->assertSame('{"ok":true}', $client->post('https://mock.omnipayment.test/pay', '{"a":1}'));
        $this->assertCount(1, $this->history);
        $this->assertSame('omnipayment-php/0.1.0', $this->history[0]['request']->getHeaderLine('User-Agent'));
        $this->assertSame('POST', $this->history[0]['request']->getMethod());
    }

    public function testEmptySuccessfulBodyIsReturnedAsEmptyString(): void
    {
        $client = $this->client([
            new Response(200, [], ''),
        ]);

        $this->assertSame('', $client->post('https://mock.omnipayment.test/pay', 'x'));
    }

    /**
     * @return list<array{0: int}>
     */
    public static function errorStatusProvider(): array
    {
        return [
            [400],
            [401],
            [403],
            [429],
            [500],
            [502],
            [503],
        ];
    }

    #[DataProvider('errorStatusProvider')]
    public function testNonSuccessStatusThrowsGatewayException(int $status): void
    {
        $client = $this->client([
            new Response($status, [], 'upstream-error'),
        ]);

        try {
            $client->post('https://mock.omnipayment.test/pay', 'payload');
            $this->fail('HTTP ' . $status . ' must fail.');
        } catch (GatewayException $e) {
            $this->assertSame("Gateway HTTP request failed with status {$status}.", $e->getMessage());
            $this->assertSame($status, $e->context()['status'] ?? null);
            $this->assertSame('upstream-error', $e->context()['body'] ?? null);
        }
    }

    public function testTimeoutIsWrappedAsGatewayException(): void
    {
        $client = $this->client([
            new ConnectException('cURL error 28: Operation timed out', new Request('POST', 'https://mock.omnipayment.test/pay')),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('HTTP request failed:');
        $client->post('https://mock.omnipayment.test/pay', 'payload');
    }

    public function testConnectionRefusedIsWrappedAsGatewayException(): void
    {
        $client = $this->client([
            new ConnectException('cURL error 7: Failed to connect: Connection refused', new Request('POST', 'https://mock.omnipayment.test/pay')),
        ]);

        try {
            $client->post('https://mock.omnipayment.test/pay', 'payload');
            $this->fail('Connection refused must fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('Connection refused', $e->getMessage());
            $this->assertInstanceOf(ConnectException::class, $e->getPrevious());
        }
    }

    public function testPostJsonDecodesObjectPayload(): void
    {
        $client = $this->client([
            new Response(200, ['Content-Type' => 'application/json'], '{"status":"ok","amount":14990}'),
        ]);

        $decoded = $client->postJson('https://mock.omnipayment.test/pay', ['orderId' => 'SIP-1']);
        $this->assertSame('ok', $decoded['status']);
        $this->assertSame(14990, $decoded['amount']);
        $this->assertSame('application/json', $this->history[0]['request']->getHeaderLine('Content-Type'));
    }

    public function testPostJsonRejectsInvalidJson(): void
    {
        $client = $this->client([
            new Response(200, [], '{not-json'),
        ]);

        try {
            $client->postJson('https://mock.omnipayment.test/pay', ['a' => 1]);
            $this->fail('Invalid JSON must fail.');
        } catch (GatewayException $e) {
            $this->assertSame('Gateway returned invalid JSON.', $e->getMessage());
            $this->assertSame('{not-json', $e->context()['body'] ?? null);
        }
    }

    public function testPostJsonRejectsJsonList(): void
    {
        $client = $this->client([
            new Response(200, [], '[1,2]'),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway returned invalid JSON.');
        $client->postJson('https://mock.omnipayment.test/pay', ['a' => 1]);
    }

    public function testHttpErrorContextRedactsSensitiveBodyFields(): void
    {
        $client = $this->client([
            new Response(500, [], '{"pan":"5521010140829928","cvv":"000","password":"secret-pass","status":"error"}'),
        ]);

        try {
            $client->post('https://mock.omnipayment.test/pay', 'payload');
            $this->fail('HTTP 500 must fail.');
        } catch (GatewayException $e) {
            $encoded = json_encode($e->context(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('5521010140829928', $encoded);
            $this->assertStringNotContainsString('secret-pass', $encoded);
            $this->assertStringNotContainsString('"cvv"', $encoded);
            $this->assertStringContainsString('error', $encoded);
        }
    }

    public function testPostJsonRejectsEmptyBody(): void
    {
        $empty = $this->client([
            new Response(200, [], ''),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway returned invalid JSON.');
        $empty->postJson('https://mock.omnipayment.test/pay', ['a' => 1]);
    }

    public function testPostXmlAndFormHelpersSendExpectedContentTypes(): void
    {
        $client = $this->client([
            new Response(200, [], '<ok/>'),
            new Response(200, [], '<ok/>'),
            new Response(200, [], '<ok/>'),
            new Response(200, [], '<ok/>'),
        ]);

        $this->assertSame('<ok/>', $client->postXml('https://mock.omnipayment.test/xml', '<VposRequest/>'));
        $this->assertSame('application/xml', $this->history[0]['request']->getHeaderLine('Content-Type'));

        $this->assertSame('<ok/>', $client->postForm('https://mock.omnipayment.test/form', ['a' => '1']));
        $this->assertSame('application/x-www-form-urlencoded', $this->history[1]['request']->getHeaderLine('Content-Type'));

        $this->assertSame('<ok/>', $client->postPrmstr('https://mock.omnipayment.test/prmstr', '<VposRequest/>'));
        $this->assertSame('prmstr=<VposRequest/>', (string) $this->history[2]['request']->getBody());

        $this->assertSame('<ok/>', $client->postSoap('https://mock.omnipayment.test/soap', '<Envelope/>', 'MakePayment'));
        $this->assertSame('"MakePayment"', $this->history[3]['request']->getHeaderLine('SOAPAction'));
    }

    public function testFailedRequestIsNotRetriedAutomatically(): void
    {
        $client = $this->client([
            new Response(500, [], 'fail'),
            new Response(200, [], 'should-not-be-used'),
        ]);

        try {
            $client->post('https://mock.omnipayment.test/pay', 'payload');
            $this->fail('HTTP 500 must fail.');
        } catch (GatewayException) {
        }

        $this->assertCount(1, $this->history);
    }

    public function testHttpErrorContextDoesNotIncludeRequestSecretsWhenBodyOmitsThem(): void
    {
        $client = $this->client([
            new Response(500, [], 'gateway unavailable'),
        ]);

        try {
            $client->post('https://mock.omnipayment.test/pay', 'Pan=5521010140829928&Cvv=000&Password=secret-pass');
            $this->fail('HTTP 500 must fail.');
        } catch (GatewayException $e) {
            $encoded = $e->getMessage() . json_encode($e->context(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('5521010140829928', $encoded);
            $this->assertStringNotContainsString('secret-pass', $encoded);
            $this->assertStringNotContainsString('Cvv=000', $encoded);
        }
    }

    /**
     * @param list<Response|ConnectException> $responses
     */
    private function client(array $responses): HttpClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new HttpClient([
            'guzzle' => new GuzzleClient([
                'handler' => $stack,
                'http_errors' => false,
            ]),
        ]);
    }

    private function guzzleOf(HttpClient $client): GuzzleClient
    {
        $property = new ReflectionProperty(HttpClient::class, 'guzzle');
        $guzzle = $property->getValue($client);
        $this->assertInstanceOf(GuzzleClient::class, $guzzle);

        return $guzzle;
    }
}
