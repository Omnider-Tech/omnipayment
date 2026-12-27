<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Http;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\Denizbank\DenizbankGateway;
use OmniPayment\Gateways\Garanti\GarantiGateway;
use OmniPayment\Gateways\Kuveyt\KuveytGateway;
use OmniPayment\Gateways\Metropol\MetropolGateway;
use OmniPayment\Gateways\Moka\MokaGateway;
use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Gateways\Param\ParamGateway;
use OmniPayment\Gateways\Paratika\ParatikaGateway;
use OmniPayment\Gateways\Paycell\PaycellGateway;
use OmniPayment\Gateways\PayTr\PayTrGateway;
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Gateways\Sipay\SipayGateway;
use OmniPayment\Gateways\Ticket\TicketGateway;
use OmniPayment\Gateways\TokenFlex\TokenFlexGateway;
use OmniPayment\Gateways\Tosla\ToslaGateway;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use PHPUnit\Framework\TestCase;

final class InfrastructureTransportTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testGarantiInvalidXmlIsUnreadable(): void
    {
        $gateway = new GarantiGateway($this->garantiConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-xml')]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testDenizbankInvalidBodyIsUnreadable(): void
    {
        $gateway = new DenizbankGateway($this->denizbankConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], '')]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testPayTrInvalidJsonIsUnreadable(): void
    {
        $gateway = new PayTrGateway($this->paytrConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testParamInvalidSoapIsUnreadable(): void
    {
        $gateway = new ParamGateway($this->paramConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-xml')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testKuveytInvalidXmlFailsQuery(): void
    {
        $gateway = new KuveytGateway($this->kuveytConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-xml')]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testVakifKatilimInvalidXmlIsUnreadable(): void
    {
        $gateway = new VakifKatilimGateway($this->vakifKatilimConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-xml')]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testMokaInvalidJsonIsRejected(): void
    {
        $gateway = new MokaGateway($this->mokaConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testToslaInvalidJsonIsRejected(): void
    {
        $gateway = new ToslaGateway($this->toslaConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testSipayInvalidJsonIsRejected(): void
    {
        $gateway = new SipayGateway($this->sipayConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], json_encode($this->sipayToken(), JSON_THROW_ON_ERROR)),
                new Response(200, [], 'not-json'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testParatikaInvalidJsonIsRejected(): void
    {
        $gateway = new ParatikaGateway($this->paratikaConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testPaycellInvalidJsonIsRejected(): void
    {
        $gateway = new PaycellGateway($this->paycellConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'SIP10045'));
    }

    public function testSetcardInvalidJsonIsRejected(): void
    {
        $gateway = new SetcardGateway($this->setcardConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'order-1001', amount: 4387));
    }

    public function testMultinetInvalidJsonIsRejected(): void
    {
        $gateway = new MultinetGateway($this->multinetConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(orderId: 'order-1001'));
    }

    public function testTicketInvalidJsonIsRejected(): void
    {
        $gateway = new TicketGateway($this->ticketConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('invalid JSON');
        $gateway->query(new QueryRequest(transactionId: '55', orderId: '1001'));
    }

    public function testTokenFlexInvalidJsonIsUnreadable(): void
    {
        $gateway = new TokenFlexGateway($this->tokenflexConfig(), [
            'guzzle' => $this->guzzle([new Response(200, [], 'not-json')]),
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('unreadable');
        $gateway->query(new QueryRequest(orderId: '1001'));
    }

    public function testMetropolInvalidJsonFailsQuery(): void
    {
        $gateway = new MetropolGateway($this->metropolConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '2026-01-01T00:00:00.000Z'),
                new Response(200, [], json_encode($this->metropolToken(), JSON_THROW_ON_ERROR)),
                new Response(200, [], 'not-json'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $gateway->query(new QueryRequest(transactionId: 'tx-1'));
    }

    public function testNestPayFailedNonSecureSaleThrowsWithoutLeakingSecrets(): void
    {
        $gateway = new AkbankNestpayGateway([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'username' => 'api-user',
            'password' => 'api-pass',
            'allow_non_secure' => true,
            'test_mode' => true,
        ], [
            'guzzle' => $this->guzzle([
                new Response(200, [], '<CC5Response><Response>Declined</Response><ProcReturnCode>51</ProcReturnCode><ErrMsg>Yetersiz bakiye</ErrMsg><OrderId>SIP-10045</OrderId></CC5Response>'),
            ]),
        ]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: 14990,
                card: new Card('5521010140829928', '12', '2029', '000'),
                order: new Order('SIP-10045'),
            ));
            $this->fail('Declined NestPay sale must fail.');
        } catch (PaymentException $e) {
            $this->assertSame('Yetersiz bakiye', $e->getMessage());
            $this->assertStringNotContainsString('5521010140829928', $e->getMessage());
            $this->assertStringNotContainsString('api-pass', $e->getMessage());
            $this->assertStringNotContainsString('test-store-key', $e->getMessage());
        }
    }

    public function testGarantiHttp503FailsQueryWithoutRetry(): void
    {
        $gateway = new GarantiGateway($this->garantiConfig(), [
            'guzzle' => $this->guzzle([
                new Response(503, [], 'unavailable'),
                new Response(200, [], '<GVPSResponse/>'),
            ]),
        ]);

        try {
            $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
            $this->fail('HTTP 503 must fail.');
        } catch (GatewayException $e) {
            $this->assertSame('Gateway HTTP request failed with status 503.', $e->getMessage());
        }

        $this->assertCount(1, $this->history);
    }

    /**
     * @return array<string, mixed>
     */
    private function garantiConfig(): array
    {
        return [
            'merchant_id' => '7000679',
            'terminal_id' => '30691297',
            'password' => 'test-password',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function denizbankConfig(): array
    {
        return [
            'merchant_id' => '3123',
            'user_code' => 'api-user',
            'user_pass' => 'api-pass',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paytrConfig(): array
    {
        return [
            'merchant_id' => '100',
            'merchant_key' => 'merchant-key',
            'merchant_salt' => 'merchant-salt',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paramConfig(): array
    {
        return [
            'merchant_id' => '10738',
            'username' => 'Test',
            'password' => 'Test',
            'guid' => 'GUID-SECRET',
            'terminal_id' => '10738',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kuveytConfig(): array
    {
        return [
            'merchant_id' => '496',
            'customer_id' => '400235',
            'username' => 'apitest',
            'password' => 'api123',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vakifKatilimConfig(): array
    {
        return [
            'merchant_id' => '100',
            'customer_id' => '200',
            'username' => 'apiuser',
            'password' => 'api-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mokaConfig(): array
    {
        return [
            'dealer_code' => '250',
            'username' => 'testuser',
            'password' => 'secret',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toslaConfig(): array
    {
        return [
            'merchant_id' => '1000000494',
            'username' => 'api-user',
            'password' => 'api-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sipayConfig(): array
    {
        return [
            'app_id' => 'app-id',
            'app_secret' => 'app-secret',
            'merchant_key' => 'merchant-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paratikaConfig(): array
    {
        return [
            'merchant' => '10000000',
            'merchant_user' => 'api@merchant.test',
            'merchant_password' => 'secret',
            'secret_key' => 'hash-secret',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paycellConfig(): array
    {
        return [
            'application_name' => 'PAYCELLTEST',
            'application_pwd' => 'PaycellTestPassword',
            'secure_code' => 'PAYCELL12345',
            'merchant_code' => '9998',
            'msisdn' => '5551112233',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function setcardConfig(): array
    {
        return [
            'merchant_id' => '111111',
            'terminal_id' => '55555555',
            'store_key' => 'store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function multinetConfig(): array
    {
        return [
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'salt_key' => 'salt-key',
            'token' => 'user-token',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketConfig(): array
    {
        return [
            'merchant_no' => 'merchant',
            'terminal_no' => 'terminal',
            'password' => 'dummy-password',
            'hash_key' => 'key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenflexConfig(): array
    {
        return [
            'merchant_no' => 10001,
            'terminal_no' => 20002,
            'username' => 'oas-user',
            'password' => 'oas-pass',
            'ois_username' => 'ois-user',
            'ois_password' => 'ois-pass',
            'test_mode' => true,
            'status_poll_delay_ms' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function metropolConfig(): array
    {
        return [
            'consumer_id' => '10001',
            'consumer_name' => 'demo-user',
            'ref_no' => '20002',
            'access_key' => 'demo-access-key',
            'salt_key' => '1234567890123456',
            'merchant_code' => '0000000001',
            'terminal_code' => '0000000002',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sipayToken(): array
    {
        return [
            'status_code' => 100,
            'status_description' => 'Successfully Generated token',
            'data' => [
                'token' => 'sipay-token',
                'is_3d' => 1,
                'expires_at' => '2099-01-01 00:00:00',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function metropolToken(): array
    {
        return [
            'success' => true,
            'responseCode' => 0,
            'responseMessage' => 'OK',
            'data' => [
                'token' => 'metro-token',
                'expiration' => '2099-01-01T00:00:00Z',
            ],
        ];
    }

    /**
     * @param list<Response> $responses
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
