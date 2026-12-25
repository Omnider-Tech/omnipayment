<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Sipay;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Sipay\SipayGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Customer;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\SipayHash;
use PHPUnit\Framework\TestCase;

final class SipayGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new SipayGateway(['app_id' => 'app']);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new SipayGateway($this->config() + [
            'api_base_url' => 'http://provisioning.sipay.com.tr/ccpayment',
        ]);
    }

    public function testTestModeSelectsProvisioningEndpoint(): void
    {
        $gateway = new SipayGateway($this->config());
        $this->assertSame('sipay', $gateway->name());
        $this->assertSame('https://provisioning.sipay.com.tr/ccpayment', $this->apiBaseOf($gateway));
    }

    public function testLiveModeSelectsAppEndpoint(): void
    {
        $gateway = new SipayGateway($this->config(['test_mode' => false]));
        $this->assertSame('https://app.sipay.com.tr/ccpayment', $this->apiBaseOf($gateway));
    }

    public function testPaymentClientFactoryUsesSipay(): void
    {
        $this->assertSame('sipay', PaymentClient::make('sipay', $this->config())->gateway()->name());
        $this->assertSame('sipay', PaymentClient::sipay($this->config())->gateway()->name());
    }

    public function testHashV2MatchesDocumentedExample(): void
    {
        $hash = (new SipayHash())->generate(['100', '1', 'TRY', 'merchant_example', '20260001'], 'example_app_secret');
        $this->assertSame('2c7f66fa4f0c16a413af7c639af9971c469a7a1f13ee98b8f010e83182cd9f85', $hash);
        $this->assertTrue((new SipayHash())->verify(
            ['1', '100.00', 'INV-DOCS-001', 'ORD-DOCS-001', 'TRY'],
            '2cbe480fb9d6104c3eacf3cc5a479b04f68d3dee5021e9cf45a48018e375b2b4',
            'example_app_secret',
        ));
    }

    public function testNonSecurePaySendsHashAndToken(): void
    {
        $gateway = new SipayGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status_code' => 100,
                    'status_description' => 'Payment process successful',
                    'data' => [
                        'payment_status' => 1,
                        'transaction_type' => 'Auth',
                        'order_id' => 'VP100',
                        'invoice_id' => 'INV-100',
                        'auth_code' => 'P81865',
                        'host_reference_id' => '602700434484',
                        'error_code' => 100,
                    ],
                ]),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 10000,
            currency: 'TRY',
            card: $this->card(),
            order: new Order('INV-100'),
            clientIp: '127.0.0.1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('VP100', $response->transactionId);
        $this->assertStringContainsString('/api/token', (string) $this->history[0]['request']->getUri());
        $this->assertSame('Bearer sipay-token', $this->history[1]['request']->getHeaderLine('Authorization'));
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('100.00', $payload['total']);
        $this->assertSame('INV-100', $payload['invoice_id']);
        $this->assertSame(
            (new SipayHash())->generate(['100.00', '1', 'TRY', 'merchant-key', 'INV-100'], 'app-secret'),
            $payload['hash_key'],
        );
        $this->assertArrayNotHasKey('cc_no', $response->raw);
        $this->assertSame('customer@example.com', $payload['bill_email']);
    }

    public function testPayWithoutCardCreatesPurchaseLink(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status' => true,
                    'status_code' => 100,
                    'success_message' => 'Success !',
                    'link' => 'https://provisioning.sipay.com.tr/ccpayment/makepayment/VP100',
                    'order_id' => 'VP100',
                ]),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 10000,
            order: new Order('INV-100'),
            customer: new Customer(name: 'Jane Doe', email: 'jane@example.com'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('VP100', $response->transactionId);
        $this->assertStringContainsString('/purchase/link', (string) $this->history[1]['request']->getUri());
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('jane@example.com', $payload['bill_email']);
        $this->assertSame('Jane', $payload['name']);
        $this->assertSame('Doe', $payload['surname']);
    }

    public function testCreatePaymentFormReturnsLink(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status' => true,
                    'status_code' => 100,
                    'success_message' => 'Success !',
                    'link' => 'https://provisioning.sipay.com.tr/ccpayment/makepayment/VP100',
                    'order_id' => 'VP100',
                ]),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 10000,
            order: new Order('INV-100'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));

        $this->assertSame('https://provisioning.sipay.com.tr/ccpayment/makepayment/VP100', $form->action);
        $this->assertSame('INV-100', $form->orderId);
        $invoice = json_decode((string) json_decode((string) $this->history[1]['request']->getBody(), true)['invoice'], true);
        $this->assertSame('100.00', $invoice['total']);
        $this->assertSame('INV-100', $invoice['invoice_id']);
    }

    public function testCreateThreeDFormReturnsHtml(): void
    {
        $html = '<html><body><form id="3dsForm"></form></body></html>';
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                new Response(200, ['Content-Type' => 'text/html'], $html),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 5555,
            card: $this->card(),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            order: new Order('INV-3D'),
            clientIp: '127.0.0.1',
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame($html, $form->html);
        $this->assertStringContainsString('/api/paySmart3D', (string) $this->history[1]['request']->getUri());
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('55.55', $payload['total']);
        $this->assertSame('https://merchant.example/ok', $payload['return_url']);
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $this->expectException(VerificationException::class);
        (new SipayGateway($this->config()))->verify(new VerifyRequest(
            payload: [
                'payment_status' => '1',
                'total' => '100.00',
                'invoice_id' => 'INV-100',
                'order_id' => 'VP100',
                'currency_code' => 'TRY',
                'hash_key' => str_repeat('a', 64),
            ],
            verifyEnrollmentRequestId: 'INV-100',
            amount: 10000,
        ));
    }

    public function testVerifyAcceptsValidHash(): void
    {
        $hash = (new SipayHash())->generate(['1', '100.00', 'INV-100', 'VP100', 'TRY'], 'app-secret');
        $response = (new SipayGateway($this->config()))->verify(new VerifyRequest(
            payload: [
                'payment_status' => '1',
                'total' => '100.00',
                'invoice_id' => 'INV-100',
                'order_id' => 'VP100',
                'currency_code' => 'TRY',
                'hash_key' => $hash,
                'md_status' => '1',
            ],
            verifyEnrollmentRequestId: 'INV-100',
            amount: 10000,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('VP100', $response->mpiTransactionId);
    }

    public function testVerifyAcceptsSaleWebhookHash(): void
    {
        $hash = (new SipayHash())->generate(['Completed', '100', 'INV-100', 'VP100', 'TRY'], 'app-secret');
        $response = (new SipayGateway($this->config()))->verify(new VerifyRequest(
            payload: [
                'status' => 'Completed',
                'payment_status' => '1',
                'total' => '100',
                'invoice_id' => 'INV-100',
                'order_id' => 'VP100',
                'currency_code' => 'TRY',
                'hash_key' => $hash,
            ],
            verifyEnrollmentRequestId: 'INV-100',
            amount: 10000,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
    }

    public function testQueryReadsCompletedStatus(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status_code' => 100,
                    'transaction_status' => 'Completed',
                    'order_id' => 'VP100',
                    'invoice_id' => 'INV-100',
                    'transaction_id' => 'TX-1',
                ]),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(orderId: 'INV-100'));
        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame(
            (new SipayHash())->generate(['INV-100', 'merchant-key'], 'app-secret'),
            $payload['hash_key'],
        );
    }

    public function testRefundAndCancelUseRefundEndpoint(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json(['status_code' => 100, 'status_description' => 'Refund completed successfully', 'order_no' => 'VP100', 'invoice_id' => 'INV-100', 'ref_no' => '1']),
                $this->json([
                    'status_code' => 100,
                    'transaction_status' => 'Completed',
                    'transaction_type' => 'Auth',
                    'invoice_id' => 'INV-100',
                    'product_price' => '100.00',
                ]),
                $this->json(['status_code' => 100, 'status_description' => 'Refund completed successfully', 'order_no' => 'VP100', 'invoice_id' => 'INV-100', 'ref_no' => '1']),
            ]),
        ]);

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'INV-100', amount: 2500));
        $this->assertTrue($refund->success);
        $refundPayload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('25.00', $refundPayload['amount']);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'INV-100'));
        $this->assertTrue($cancel->success);
        $this->assertStringContainsString('/api/checkstatus', (string) $this->history[2]['request']->getUri());
        $cancelPayload = json_decode((string) $this->history[3]['request']->getBody(), true);
        $this->assertSame('0', $cancelPayload['amount']);
    }

    public function testCancelPreAuthUsesConfirmPayment(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status_code' => 100,
                    'transaction_status' => 'Completed',
                    'transaction_type' => 'Pre-Authorization',
                    'invoice_id' => 'INV-PRE',
                    'product_price' => '100.00',
                ]),
                $this->json([
                    'status_code' => 100,
                    'status_description' => 'The transaction has been Approved',
                    'order_id' => 'VP-PRE',
                    'invoice_id' => 'INV-PRE',
                ]),
            ]),
        ]);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'INV-PRE'));
        $this->assertTrue($cancel->success);
        $this->assertStringContainsString('/api/confirmPayment', (string) $this->history[2]['request']->getUri());
        $payload = json_decode((string) $this->history[2]['request']->getBody(), true);
        $this->assertSame(2, $payload['status']);
        $this->assertSame('100.00', $payload['total']);
    }

    public function testCaptureConfirmsPreAuth(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status_code' => 100,
                    'status_description' => 'The transaction has been Approved',
                    'order_id' => 'VP-PRE',
                    'invoice_id' => 'INV-PRE',
                ]),
            ]),
        ]);

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'INV-PRE', amount: 10000));
        $this->assertTrue($capture->success);
        $this->assertStringContainsString('/api/confirmPayment', (string) $this->history[1]['request']->getUri());
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame(1, $payload['status']);
        $this->assertSame('100.00', $payload['total']);
        $this->assertSame(
            (new SipayHash())->generate(['merchant-key', 'INV-PRE', '1'], 'app-secret'),
            $payload['hash_key'],
        );
    }

    public function testQueryInstallmentsReadsGetPos(): void
    {
        $gateway = new SipayGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenBody()),
                $this->json([
                    'status_code' => 100,
                    'status_description' => 'Successfull',
                    'data' => [
                        ['installments_number' => 1, 'amount_to_be_paid' => '100.00'],
                        ['installments_number' => 3, 'amount_to_be_paid' => '105.00'],
                    ],
                ]),
            ]),
        ]);

        $result = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 10000,
            card: $this->card(),
            installment: 3,
        ));
        $this->assertTrue($result->success);
        $this->assertSame(10500, $result->vftAmount);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'app_id' => 'app-id',
            'app_secret' => 'app-secret',
            'merchant_key' => 'merchant-key',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'test_mode' => true,
        ];
    }

    private function card(): Card
    {
        return new Card('4508034508034509', '12', '2030', '000', 'John Doe');
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenBody(): array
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
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function apiBaseOf(SipayGateway $gateway): string
    {
        $property = new \ReflectionProperty(SipayGateway::class, 'apiBase');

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
