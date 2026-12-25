<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Tosla;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Tosla\ToslaCurrency;
use OmniPayment\Gateways\Tosla\ToslaGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\ToslaHash;
use PHPUnit\Framework\TestCase;

final class ToslaGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new ToslaGateway(['merchant_id' => '1000000494']);
    }

    public function testTestModeSelectsToslaEndpoints(): void
    {
        $gateway = new ToslaGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('tosla', $gateway->name());
        $this->assertSame('https://prepentegrasyon.tosla.com/api/Payment', $endpoints['api']);
        $this->assertSame('https://prepentegrasyon.tosla.com/api/Payment/ProcessCardForm', $endpoints['three_d']);
    }

    public function testLiveModeSelectsToslaEndpoints(): void
    {
        $gateway = new ToslaGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://entegrasyon.tosla.com/api/Payment', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesTosla(): void
    {
        $this->assertSame('tosla', PaymentClient::make('tosla', $this->config())->gateway()->name());
        $this->assertSame('tosla', PaymentClient::tosla($this->config())->gateway()->name());
    }

    public function testCurrencyNumericCodes(): void
    {
        $this->assertSame(949, ToslaCurrency::tryFromRequest('TRY')?->numeric());
        $this->assertSame(840, ToslaCurrency::tryFromRequest('USD')?->numeric());
        $this->assertNull(ToslaCurrency::tryFromRequest('CHF'));
    }

    public function testCreateThreeDFormStartsSessionAndPostsCard(): void
    {
        $gateway = new ToslaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Code' => 0, 'ThreeDSessionId' => 'SESSION-1']),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('SESSION-1', $form->fields['ThreeDSessionId']);
        $this->assertSame('12/30', $form->fields['ExpireDate']);
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(14990, $body['amount']);
        $this->assertSame(949, $body['currency']);
        $this->assertSame(0, $body['installmentCount']);
        $this->assertArrayNotHasKey('apiPass', $body);
        $expected = (new ToslaHash())->request('api-pass', '1000000494', 'api-user', (string) $body['rnd'], (string) $body['timeSpan']);
        $this->assertSame($expected, $body['hash']);
        $this->assertStringContainsString('/threeDPayment', (string) $this->history[0]['request']->getUri());
    }

    public function testCreatePaymentFormUsesHostSession(): void
    {
        $gateway = new ToslaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Code' => 0, 'ThreeDSessionId' => 'SESSION-HOST']),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://prepentegrasyon.tosla.com/api/Payment/threeDSecure/SESSION-HOST', $form->action);
    }

    public function testVerifyAcceptsCallbackHash(): void
    {
        $gateway = new ToslaGateway($this->config());
        $verify = $gateway->verify(new VerifyRequest(
            payload: $this->callbackPayload(),
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($verify->success);
        $this->assertSame('SIP-10045', $verify->mpiTransactionId);
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $gateway = new ToslaGateway($this->config());
        $payload = $this->callbackPayload();
        $payload['Hash'] = 'bad';

        $this->expectException(VerificationException::class);
        $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormQueriesAfterCallback(): void
    {
        $gateway = new ToslaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->inquiryResponse()),
            ]),
        ]);

        $paid = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->callbackPayload(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($paid->success);
        $this->assertSame(TransactionStatus::Paid, $paid->status);
    }

    public function testNonSecureRequiresAllowFlag(): void
    {
        $gateway = new ToslaGateway($this->config());
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));
    }

    public function testNonSecureSaleAndFollowUpOperations(): void
    {
        $gateway = new ToslaGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'BankResponseCode' => '00',
                    'OrderId' => 'SIP-10045',
                    'TransactionId' => 'TX-1',
                    'HostReferenceNumber' => 'RRN-1',
                    'AuthCode' => '123456',
                ]),
                $this->json($this->inquiryResponse()),
                $this->json(['Code' => 0, 'OrderId' => 'SIP-10045', 'TransactionId' => 'TX-2']),
                $this->json(['Code' => 0, 'OrderId' => 'SIP-10045', 'TransactionId' => 'TX-3']),
                $this->json(['Code' => 0, 'OrderId' => 'SIP-10045', 'TransactionId' => 'TX-4']),
                $this->json(['Code' => 0, 'OrderId' => 'SIP-PRE', 'TransactionId' => 'TX-5']),
            ]),
        ]);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));
        $this->assertTrue($paid->success);
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('1230', $body['expireDate']);
        $this->assertStringContainsString('/Payment', (string) $this->history[0]['request']->getUri());

        $query = $gateway->query(new QueryRequest(orderId: 'SIP-10045', amount: 14990));
        $this->assertTrue($query->success);

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP-10045', amount: 14990, orderId: 'SIP-10045'));
        $this->assertTrue($refund->success);

        $partial = $gateway->partialRefund(new PartialRefundRequest(referenceTransactionId: 'SIP-10045', amount: 1000, orderId: 'SIP-10045'));
        $this->assertTrue($partial->success);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP-PRE', amount: 14990));
        $this->assertTrue($capture->success);
    }

    public function testQueryInstallmentsUsesGetInstallmentOptions(): void
    {
        $gateway = new ToslaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Code' => 0,
                    'InstallmentOptions' => [
                        ['Installment' => 1, 'Amount' => 14990],
                        ['Installment' => 3, 'Amount' => 15440],
                    ],
                ]),
            ]),
        ]);

        $result = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            installment: 3,
        ));

        $this->assertTrue($result->success);
        $this->assertSame(15440, $result->vftAmount);
        $this->assertStringContainsString('/GetInstallmentOptions', (string) $this->history[0]['request']->getUri());
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(14990, $body['amount']);
    }

    public function testQueryDetailedReadsHistory(): void
    {
        $gateway = new ToslaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Code' => 0,
                    'OrderId' => 'SIP-10045',
                    'Transactions' => [
                        ['Type' => 'SALE', 'Amount' => 14990, 'TransactionId' => 'TX-1'],
                        ['Type' => 'REFUND', 'Amount' => 1000, 'TransactionId' => 'TX-2', 'TransactionDate' => '2026-12-25'],
                    ],
                ]),
            ]),
        ]);

        $detail = $gateway->queryDetailed(new QueryDetailedRequest('SIP-10045'));
        $this->assertTrue($detail->success);
        $this->assertSame('refunded', $detail->status);
        $this->assertSame(14990, $detail->transactionAmount);
        $this->assertSame(1000, $detail->refundTransactionAmount);
        $this->assertSame(13990, $detail->netTransactionAmount);
        $this->assertSame('TX-2', $detail->refunds[0]['referenceNumber']);
        $this->assertStringContainsString('/history', (string) $this->history[0]['request']->getUri());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '1000000494',
            'username' => 'api-user',
            'password' => 'api-pass',
            'test_mode' => true,
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function callbackPayload(): array
    {
        $payload = [
            'HashParameters' => 'ClientId,ApiUser,OrderId,MdStatus,BankResponseCode',
            'OrderId' => 'SIP-10045',
            'MdStatus' => '1',
            'BankResponseCode' => '00',
            'BankResponseMessage' => 'OK',
        ];
        $payload['Hash'] = (new ToslaHash())->callback($payload, 'api-pass', '1000000494', 'api-user');

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function inquiryResponse(): array
    {
        return [
            'Code' => 0,
            'BankResponseCode' => '00',
            'OrderId' => 'SIP-10045',
            'TransactionId' => 'TX-1',
            'AuthCode' => '123456',
            'HostReferenceNumber' => 'RRN-1',
            'Amount' => 14990,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(array $payload): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(ToslaGateway $gateway): array
    {
        $property = new \ReflectionProperty(ToslaGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }

    /**
     * @param list<Response|callable> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack]);
    }
}
