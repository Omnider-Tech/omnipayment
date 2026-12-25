<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Metropol;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Metropol\MetropolGateway;
use OmniPayment\Gateways\Metropol\Support\MetropolCrypto;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\TestCase;

final class MetropolGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new MetropolGateway([
            'consumer_id' => '100',
            'consumer_name' => 'demo',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new MetropolGateway($this->config() + [
            'api_base_url' => 'http://testapi.metropolcard.com',
        ]);
    }

    public function testConstructorRejectsInvalidSaltKeyLength(): void
    {
        $this->expectException(GatewayException::class);
        new MetropolGateway($this->config(['salt_key' => 'short-key']));
    }

    public function testTestModeSelectsTestEndpoint(): void
    {
        $gateway = new MetropolGateway($this->config());
        $this->assertSame('metropol', $gateway->name());
        $this->assertSame('https://testapi.metropolcard.com', $this->baseUrlOf($gateway));
    }

    public function testPaymentClientFactoryUsesMetropol(): void
    {
        $client = PaymentClient::make('metropol', $this->config());

        $this->assertSame('metropol', $client->gateway()->name());
        $this->assertSame('metropol', PaymentClient::metropol($this->config())->gateway()->name());
    }

    public function testPaySendsOtpAndKeepsPending(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle($this->otpFlowResponses()),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '6375780100004386',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertTrue($response->raw['otpRequired']);
        $this->assertSame('otp-ref-1', $response->raw['otpRefCode']);
        $this->assertSame(1, $response->raw['productId']);
        $this->assertArrayNotHasKey('CardNo', $response->raw);
        $this->assertSame('637578******4386', $response->raw['cardMasked']);

        $this->assertStringContainsString('/GenerateToken/getdate', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/auth/v1/generatetoken', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('/usablewalletlist', (string) $this->history[2]['request']->getUri());
        $this->assertStringContainsString('/sendotp', (string) $this->history[3]['request']->getUri());
        $this->assertSame('Bearer metro-token', $this->history[3]['request']->getHeaderLine('Authorization'));

        $otpPayload = json_decode((string) $this->history[3]['request']->getBody(), true);
        $this->assertSame('6375780100004386', $otpPayload['UserRefNo']);
        $this->assertSame('1', $otpPayload['UserRefType']);
        $this->assertEquals(10.25, $otpPayload['TransactionAmount']);

        $tokenPayload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertNotSame('', $tokenPayload['SecureAccessData']);
        $this->assertArrayNotHasKey('AccessKey', $tokenPayload);
    }

    public function testPayRejectsShortCardNumber(): void
    {
        $this->expectException(PaymentException::class);
        (new MetropolGateway($this->config()))->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '1234',
        ));
    }

    public function testPayRequiresWalletChoiceWhenMultipleWalletsExist(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
                $this->json($this->tokenBody()),
                $this->json([
                    'ResponseCode' => 0,
                    'Wallets' => [
                        ['WalletId' => 1, 'ProductId' => 1, 'WalletName' => 'MARKET', 'ProductName' => 'RESTO'],
                        ['WalletId' => 1, 'ProductId' => 2, 'WalletName' => 'MARKET', 'ProductName' => 'GIFT'],
                    ],
                ]),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '6375780100004386',
        ));
    }

    public function testPayRejectsAmbiguousWalletId(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
                $this->json($this->tokenBody()),
                $this->json([
                    'ResponseCode' => 0,
                    'Wallets' => [
                        ['WalletId' => 1, 'ProductId' => 1, 'WalletName' => 'MARKET', 'ProductName' => 'RESTO'],
                        ['WalletId' => 1, 'ProductId' => 2, 'WalletName' => 'MARKET', 'ProductName' => 'GIFT'],
                    ],
                ]),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '6375780100004386',
            walletId: 1,
        ));
    }

    public function testVerifyOtpCompletesSale(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                ...$this->otpFlowResponses(),
                $this->json([
                    'ResponseCode' => 0,
                    'ResponseMessage' => 'Harcama başarılı.',
                    'SaleRefCode' => 'sale-1001',
                    'TransactionId' => 555001,
                    'CardNo' => '637578******4386',
                ]),
            ]),
        ]);

        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '6375780100004386',
        ));

        $otp = $gateway->verifyOtp(new VerifyOtpRequest('sale-1001', 1025, '123456'));

        $this->assertTrue($otp->success);
        $this->assertSame('paid', $otp->raw['status']);
        $this->assertSame('555001', $otp->raw['transactionId']);
        $this->assertStringContainsString('/salewithotp', (string) $this->history[4]['request']->getUri());

        $payload = json_decode((string) $this->history[4]['request']->getBody(), true);
        $this->assertSame('otp-ref-1', $payload['OtpRefCode']);
        $this->assertSame('123456', $payload['Otp']);
        $this->assertSame(1, $payload['ProductId']);
        $this->assertSame(7, $payload['WalletId']);
        $this->assertSame('', $payload['BranchName']);
        $this->assertEquals(10.25, $payload['TransactionAmount']);
    }

    public function testResendOtp(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                ...$this->otpFlowResponses(),
                $this->json(['ResponseCode' => 0, 'OtpRefCode' => 'otp-ref-2', 'ResponseMessage' => 'OTP gönderildi.']),
            ]),
        ]);

        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('sale-1001'),
            paymentCode: '6375780100004386',
        ));

        $resent = $gateway->resendOtp(new ResendOtpRequest('sale-1001'));
        $this->assertTrue($resent->success);
        $this->assertSame('otp-ref-2', $resent->raw['otpRefCode']);
    }

    public function testQueryReadsSaleInfo(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
                $this->json($this->tokenBody()),
                $this->json([
                    'ResponseCode' => 0,
                    'TransactionId' => 555001,
                    'TransactionAmount' => 10.25,
                    'CardHolder' => ['CardNo' => '637578******4386'],
                ]),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(transactionId: '555001'));
        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $this->assertSame(1025, $query->transactions[0]['amount']);
        $this->assertArrayNotHasKey('CardNo', $query->raw['CardHolder'] ?? []);
    }

    public function testQueryRequiresTransactionId(): void
    {
        $this->expectException(\OmniPayment\Exceptions\QueryException::class);
        (new MetropolGateway($this->config()))->query(new QueryRequest(orderId: 'sale-1001'));
    }

    public function testRefundAndPartialRefundAndCancel(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
                $this->json($this->tokenBody()),
                $this->json(['ResponseCode' => 0, 'TransactionId' => 555001, 'TransactionAmount' => 10.25]),
                $this->json(['ResponseCode' => 0, 'ResponseMessage' => 'İade başarılı.', 'TransactionId' => 555001, 'SaleRefCode' => 'sale-1001', 'ReturnType' => 2]),
                $this->json(['ResponseCode' => 0, 'TransactionId' => 555001, 'TransactionAmount' => 10.25]),
                $this->json(['ResponseCode' => 0, 'ResponseMessage' => 'Kısmi iade başarılı.', 'TransactionId' => 555001, 'ReturnType' => 2]),
                $this->json(['ResponseCode' => 0, 'TransactionId' => 555001, 'TransactionAmount' => 10.25]),
                $this->json(['ResponseCode' => 0, 'ResponseMessage' => 'İptal başarılı.', 'TransactionId' => 555001, 'ReturnType' => 1]),
            ]),
        ]);

        $refund = $gateway->refund(new RefundRequest('sale-1001', transactionId: '555001'));
        $this->assertTrue($refund->success);
        $this->assertSame(TransactionStatus::Refunded, $refund->status);

        $partial = $gateway->partialRefund(new PartialRefundRequest('sale-1001', 500, transactionId: '555001'));
        $this->assertTrue($partial->success);
        $partialPayload = json_decode((string) $this->history[5]['request']->getBody(), true);
        $this->assertEquals(5.0, $partialPayload['ReturnAmount']);
        $this->assertSame(2, $partialPayload['ReturnType']);

        $cancel = $gateway->cancel(new CancelRequest('sale-1001', transactionId: '555001'));
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);
        $cancelPayload = json_decode((string) $this->history[7]['request']->getBody(), true);
        $this->assertSame(1, $cancelPayload['ReturnType']);
    }

    public function testTokenRetriesAfterInvalidTokenCode(): void
    {
        $gateway = new MetropolGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
                $this->json($this->tokenBody()),
                $this->json(['ResponseCode' => 90003, 'ResponseMessage' => 'Token geçersiz.']),
                new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:01.000Z'),
                $this->json($this->tokenBody()),
                $this->json([
                    'ResponseCode' => 0,
                    'Wallets' => [
                        ['WalletId' => 7, 'ProductId' => 1, 'WalletName' => 'MARKET', 'ProductName' => 'RESTO'],
                    ],
                ]),
            ]),
        ]);

        $wallets = $gateway->usableWallets('6375780100004386');
        $this->assertSame(7, $wallets['Wallets'][0]['WalletId']);
        $this->assertStringContainsString('/generatetoken', (string) $this->history[4]['request']->getUri());
    }

    public function testAesEncryptionUsesKeyLength(): void
    {
        $encoded = MetropolCrypto::encryptAccessData('{"AccessKey":"demo"}', '1234567890123456');
        $decoded = openssl_decrypt(base64_decode($encoded, true) ?: '', 'aes-128-cbc', '1234567890123456', OPENSSL_RAW_DATA, str_repeat("\0", 16));
        $this->assertSame('{"AccessKey":"demo"}', $decoded);
    }

    /**
     * @return list<Response>
     */
    private function otpFlowResponses(): array
    {
        return [
            new Response(200, ['Content-Type' => 'text/plain'], '2026-12-25T13:00:00.000Z'),
            $this->json($this->tokenBody()),
            $this->json([
                'ResponseCode' => 0,
                'Wallets' => [
                    ['WalletId' => 7, 'ProductId' => 1, 'WalletName' => 'MARKET', 'ProductName' => 'RESTO'],
                ],
            ]),
            $this->json(['ResponseCode' => 0, 'ResponseMessage' => 'OTP gönderildi.', 'OtpRefCode' => 'otp-ref-1']),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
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
    private function tokenBody(): array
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
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function baseUrlOf(MetropolGateway $gateway): string
    {
        $property = new \ReflectionProperty(MetropolGateway::class, 'baseUrl');

        return (string) $property->getValue($gateway);
    }

    /**
     * @param list<Response> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack, 'http_errors' => false]);
    }
}
