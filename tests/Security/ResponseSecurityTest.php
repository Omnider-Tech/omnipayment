<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Security;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\PayTr\PayTrGateway;
use OmniPayment\Gateways\Sipay\SipayGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Support\Http\HttpClient;
use PHPUnit\Framework\TestCase;

final class ResponseSecurityTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testPayFlexNestedResultCodeDoesNotWarnAndIsNotSuccessful(): void
    {
        $gateway = $this->payflex([
            new Response(200, [], '<VposResponse><ResultCode><Code>0000</Code></ResultCode><ResultDetail>OK</ResultDetail><TransactionId>tx-1</TransactionId></VposResponse>'),
        ]);

        try {
            $gateway->pay($this->payflexSale());
            $this->fail('Nested ResultCode must not be treated as a successful payment.');
        } catch (PaymentException $e) {
            $this->assertFalse(($e->context()['ResultCode'] ?? null) === '0000');
        }
    }

    public function testPayFlexSuccessfulPaymentRawDropsPanAndPassword(): void
    {
        $gateway = $this->payflex([
            new Response(200, [], '<VposResponse><ResultCode>0000</ResultCode><ResultDetail>OK</ResultDetail><TransactionId>tx-1</TransactionId><Pan>4938410157705591</Pan><Cvv>453</Cvv><Password>123456</Password></VposResponse>'),
        ]);

        $response = $gateway->pay($this->payflexSale());

        $this->assertTrue($response->success);
        $this->assertArrayNotHasKey('Pan', $response->raw);
        $this->assertArrayNotHasKey('Cvv', $response->raw);
        $this->assertArrayNotHasKey('Password', $response->raw);
        $this->assertStringNotContainsString('4938410157705591', json_encode($response->raw, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('123456', json_encode($response->raw, JSON_THROW_ON_ERROR));
    }

    public function testPayFlexArrayTransactionIdDoesNotConvertToString(): void
    {
        $response = \OmniPayment\Gateways\PayFlex\Responses\PaymentResponse::fromVpos([
            'ResultCode' => '0000',
            'ResultDetail' => 'OK',
            'TransactionId' => ['tx-1'],
            'OrderId' => 'order-1001',
        ]);

        $this->assertTrue($response->success);
        $this->assertNull($response->transactionId);
    }

    public function testSipayJsonListIsRejected(): void
    {
        $gateway = new SipayGateway($this->sipayConfig() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([
                new Response(200, [], '{"status_code":100,"data":{"token":"sipay-token"}}'),
                new Response(200, [], '[1,2]'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Sipay returned invalid JSON.');
        $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4508034508034509', '12', '2030', '000', 'John Doe'),
            order: new Order('INV-1'),
            customer: new \OmniPayment\Models\Customer(name: 'John Doe', email: 'john@example.com'),
        ));
    }

    public function testPayTrJsonListIsNotTreatedAsSuccessfulPayment(): void
    {
        $gateway = new PayTrGateway($this->paytrConfig() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([
                new Response(200, [], '[{"status":"success"}]'),
            ]),
        ]);

        $this->expectException(GatewayException::class);
        $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4355084355084358', '12', '2030', '000', 'TEST USER'),
            order: new Order('SIP-10045'),
            customer: new \OmniPayment\Models\Customer(email: 'buyer@example.com'),
            clientIp: '1.1.1.1',
        ));
    }

    public function testHttpClientDefaultVerifyIsExplicitlyEnabled(): void
    {
        $client = new HttpClient();
        $property = new \ReflectionProperty(HttpClient::class, 'guzzle');
        $guzzle = $property->getValue($client);
        $this->assertInstanceOf(GuzzleClient::class, $guzzle);
        $this->assertTrue($guzzle->getConfig('verify'));
    }

    /**
     * @param list<Response> $responses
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

    private function payflexSale(): PaymentRequest
    {
        return new PaymentRequest(
            amount: 1050,
            card: new Card('4938410157705591', '12', '2029', '453'),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
        );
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
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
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
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
            'email' => 'buyer@example.com',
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
