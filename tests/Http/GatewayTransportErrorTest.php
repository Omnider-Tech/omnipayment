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
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Gateways\Akbank\AkbankGateway;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\Albaraka\AlbarakaGateway;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
use OmniPayment\Gateways\QnbPayfor\QnbPayforGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Gateways\Yapikredi\YapikrediGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GatewayTransportErrorTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testPayFlexTimeoutIsWrapped(): void
    {
        $gateway = $this->payflex([
            new ConnectException('cURL error 28: Operation timed out', new Request('POST', 'https://mock.omnipayment.test/vpos')),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('HTTP request failed:');
        $gateway->pay($this->payflexSale());
    }

    public function testPayFlexConnectionRefusedIsWrapped(): void
    {
        $gateway = $this->payflex([
            new ConnectException('cURL error 7: Connection refused', new Request('POST', 'https://mock.omnipayment.test/vpos')),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Connection refused');
        $gateway->pay($this->payflexSale());
    }

    /**
     * @return list<array{0: int}>
     */
    public static function httpStatusProvider(): array
    {
        return [[400], [401], [403], [429], [500], [502], [503]];
    }

    #[DataProvider('httpStatusProvider')]
    public function testPayFlexHttpErrorStatusFailsSale(int $status): void
    {
        $gateway = $this->payflex([
            new Response($status, [], 'upstream'),
        ]);

        try {
            $gateway->pay($this->payflexSale());
            $this->fail('HTTP ' . $status . ' must fail PayFlex sale.');
        } catch (GatewayException $e) {
            $this->assertSame("Gateway HTTP request failed with status {$status}.", $e->getMessage());
            $this->assertCount(1, $this->history);
        }
    }

    public function testPayFlexEmptyAndInvalidXmlFailSale(): void
    {
        $empty = $this->payflex([
            new Response(200, [], ''),
        ]);

        try {
            $empty->pay($this->payflexSale());
            $this->fail('Empty PayFlex XML must fail.');
        } catch (GatewayException $e) {
            $this->assertSame('Gateway returned invalid XML.', $e->getMessage());
        }

        $invalid = $this->payflex([
            new Response(200, [], '<VposResponse><ResultCode>'),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway returned invalid XML.');
        $invalid->pay($this->payflexSale());
    }

    public function testPayFlexMissingResultCodeIsTreatedAsFailedPayment(): void
    {
        $gateway = $this->payflex([
            new Response(200, [], '<VposResponse><ResultDetail>no-code</ResultDetail></VposResponse>'),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay($this->payflexSale());
    }

    public function testPayFlexUnexpectedResultCodeValueIsTreatedAsFailedPayment(): void
    {
        $gateway = $this->payflex([
            new Response(200, [], '<VposResponse><ResultCode>OK</ResultCode><ResultDetail>unexpected-code</ResultDetail></VposResponse>'),
        ]);

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('unexpected-code');
        $gateway->pay($this->payflexSale());
    }

    public function testPayFlexFailedSaleIsNotRetriedAutomatically(): void
    {
        $gateway = $this->payflex([
            new Response(500, [], 'fail'),
            new Response(200, [], '<VposResponse><ResultCode>0000</ResultCode></VposResponse>'),
        ]);

        try {
            $gateway->pay($this->payflexSale());
            $this->fail('HTTP 500 must fail.');
        } catch (GatewayException) {
        }

        $this->assertCount(1, $this->history);
    }

    public function testNestPayInvalidAndEmptyXmlAreUnreadable(): void
    {
        $invalid = $this->nestpay([
            new Response(200, [], 'not-xml'),
        ]);

        try {
            $invalid->query(new QueryRequest(orderId: 'SIP-10045'));
            $this->fail('Invalid NestPay XML must fail.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('unreadable', $e->getMessage());
        }

        $empty = $this->nestpay([
            new Response(200, [], ''),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $empty->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testNestPayHttp401FailsQueryWithoutRetry(): void
    {
        $gateway = $this->nestpay([
            new Response(401, [], 'unauthorized'),
            new Response(200, [], '<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode></CC5Response>'),
        ]);

        try {
            $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
            $this->fail('HTTP 401 must fail.');
        } catch (GatewayException $e) {
            $this->assertSame('Gateway HTTP request failed with status 401.', $e->getMessage());
        }

        $this->assertCount(1, $this->history);
    }

    public function testNestPayMissingProcReturnCodeFailsQuery(): void
    {
        $gateway = $this->nestpay([
            new Response(200, [], '<CC5Response><OrderId>SIP-10045</OrderId></CC5Response>'),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testPayForInvalidXmlIsUnreadable(): void
    {
        $gateway = new QnbPayforGateway($this->payforConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '{]'),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testPosNetInvalidXmlIsUnreadable(): void
    {
        $gateway = new YapikrediGateway($this->posnetConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '<posnetResponse>'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('PosNet response is unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testPosNetV1InvalidJsonIsRejected(): void
    {
        $gateway = new AlbarakaGateway($this->posnetV1Config(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], 'not-json'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway returned invalid JSON.');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testAkbankInvalidJsonAndMissingResponseCodeAreUnreadable(): void
    {
        $invalid = new AkbankGateway($this->akbankConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '{bad'),
            ]),
        ]);

        try {
            $invalid->query(new QueryRequest(orderId: 'SIP-10045'));
            $this->fail('Invalid Akbank JSON must fail.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('unreadable', $e->getMessage());
        }

        $missing = new AkbankGateway($this->akbankConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '{"responseMessage":"ok"}'),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $missing->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testAkbankUnexpectedResponseCodeTypeIsUnreadable(): void
    {
        $gateway = new AkbankGateway($this->akbankConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '{"responseCode":["VPS-0000"]}'),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testIyzicoInvalidJsonIsUnreadable(): void
    {
        $gateway = new IyzicoGateway($this->iyzicoConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], 'not-json'),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testIyzicoTimeoutIsWrapped(): void
    {
        $gateway = new IyzicoGateway($this->iyzicoConfig(), [
            'guzzle' => $this->guzzle([
                new ConnectException('timed out', new Request('POST', 'https://mock.omnipayment.test/iyzico')),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    /**
     * @param list<Response|ConnectException> $responses
     */
    private function payflex(array $responses): VakifbankPayflexGateway
    {
        return new VakifbankPayflexGateway([
            'merchant_id' => '000100000013506',
            'password' => '123456',
            'terminal_no' => 'VP000579',
            'test_mode' => true,
            'allow_non_secure' => true,
        ], [
            'guzzle' => $this->guzzle($responses),
        ]);
    }

    /**
     * @param list<Response|ConnectException> $responses
     */
    private function nestpay(array $responses): AkbankNestpayGateway
    {
        return new AkbankNestpayGateway([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'username' => 'api-user',
            'password' => 'api-pass',
            'test_mode' => true,
        ], [
            'guzzle' => $this->guzzle($responses),
        ]);
    }

    private function payflexSale(): PaymentRequest
    {
        return new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payforConfig(): array
    {
        return [
            'merchant_id' => '085300000009704',
            'user_code' => 'api-user',
            'user_pass' => 'api-pass',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function posnetConfig(): array
    {
        return [
            'merchant_id' => '6706598320',
            'terminal_id' => '67005551',
            'posnet_id' => '9644',
            'enc_key' => '10,10,10,10,10,10,10,10',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function posnetV1Config(): array
    {
        return [
            'merchant_id' => '6700000001',
            'terminal_id' => '67000001',
            'posnet_id' => '1010000000000001',
            'enc_key' => '10,10,10,10,10,10,10,10',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function akbankConfig(): array
    {
        return [
            'merchant_safe_id' => str_repeat('A', 32),
            'terminal_safe_id' => str_repeat('B', 32),
            'secret_key' => 'test-secret',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function iyzicoConfig(): array
    {
        return [
            'api_key' => 'sandbox-api-key',
            'secret_key' => 'test-secret-key',
            'test_mode' => true,
        ];
    }

    /**
     * @param list<Response|ConnectException> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient([
            'handler' => $stack,
            'http_errors' => false,
        ]);
    }
}
