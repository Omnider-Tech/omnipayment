<?php

declare(strict_types=1);

namespace OmniPayment\Tests\AkbankNestpay;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\NestPay\NestPayCurrency;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\NestPayHash;
use PHPUnit\Framework\TestCase;

final class AkbankNestpayGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresClientIdAndStoreKey(): void
    {
        $this->expectException(GatewayException::class);
        new AkbankNestpayGateway([
            'client_id' => '100200300',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new AkbankNestpayGateway($this->config([
            'payment_url' => 'http://www.sanalakpos.com/fim/est3Dgate',
        ]));
    }

    public function testTestModeSelectsPaytenEndpoints(): void
    {
        $gateway = new AkbankNestpayGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('akbank_nestpay', $gateway->name());
        $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/est3Dgate', $endpoints['payment']);
        $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/api', $endpoints['api']);
    }

    public function testLiveModeSelectsSanalAkposEndpoints(): void
    {
        $gateway = new AkbankNestpayGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://www.sanalakpos.com/fim/est3Dgate', $endpoints['payment']);
        $this->assertSame('https://www.sanalakpos.com/fim/api', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesAkbankNestpay(): void
    {
        $client = PaymentClient::make('akbank_nestpay', $this->config());

        $this->assertSame('akbank_nestpay', $client->gateway()->name());
        $this->assertSame('akbank_nestpay', PaymentClient::akbankNestpay($this->config())->gateway()->name());
        $this->assertSame('akbank', PaymentClient::akbank([
            'merchant_safe_id' => str_repeat('A', 32),
            'terminal_safe_id' => str_repeat('B', 32),
            'secret_key' => 'test-secret',
            'test_mode' => true,
        ])->gateway()->name());
    }

    public function testCreatePaymentFormSignsHostingFieldsWithoutCardOrPassword(): void
    {
        $form = (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            customerEmail: 'ali@ornek.com',
        ));

        $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/est3Dgate', $form->action);
        $this->assertSame('SIP-10045', $form->fields['oid']);
        $this->assertSame('3d_pay_hosting', $form->fields['storetype']);
        $this->assertSame('ver3', $form->fields['hashAlgorithm']);
        $this->assertSame('Auth', $form->fields['TranType']);
        $this->assertSame('149.90', $form->fields['amount']);
        $this->assertSame('949', $form->fields['currency']);
        $this->assertArrayNotHasKey('store_key', $form->fields);
        $this->assertArrayNotHasKey('password', $form->fields);
        $this->assertArrayNotHasKey('pan', $form->fields);
        $this->assertSame((new NestPayHash())->generate($form->fields, 'test-store-key'), $form->fields['hash']);
        $this->assertStringNotContainsString('test-store-key', $form->html);
    }

    public function testCreatePaymentFormSendsUsdCurrencyCode(): void
    {
        $form = (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: NestPayCurrency::Usd->value,
        ));

        $this->assertSame('840', $form->fields['currency']);
    }

    public function testCreatePaymentFormMapsTlAliasToTry(): void
    {
        $form = (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));

        $this->assertSame('949', $form->fields['currency']);
    }

    public function testCreatePaymentFormSendsRubCurrencyCode(): void
    {
        $form = (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-RUB'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: NestPayCurrency::Rub->value,
        ));

        $this->assertSame('643', $form->fields['currency']);
    }

    public function testCreatePaymentFormDefaultsEmptyCurrencyToTry(): void
    {
        $form = (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-EMPTY'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: '',
        ));

        $this->assertSame('949', $form->fields['currency']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        (new AkbankNestpayGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new AkbankNestpayGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('3', $response->raw['fields']['Instalment'] ?? null);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new AkbankNestpayGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testPreAuthBuildsPreAuthForm(): void
    {
        $response = (new AkbankNestpayGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->preAuth(new PreAuthRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('PreAuth', $response->raw['fields']['TranType'] ?? null);
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('24321ABC', $response->transactionId);
        $this->assertSame('P12345', $response->authCode);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<ORDERSTATUS>QUERY</ORDERSTATUS>', $body);
        $this->assertStringContainsString('<OrderId>SIP-10045</OrderId>', $body);
        $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/api', (string) $this->history[0]['request']->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['HASH'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new AkbankNestpayGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedCallback(): void
    {
        $response = (new AkbankNestpayGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'Response' => 'Declined',
                'ProcReturnCode' => '51',
                'ErrMsg' => 'Yetersiz bakiye',
            ]),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
        $this->assertSame('51', $response->resultCode);
    }

    public function testVerifyPaymentFormRejectsAmountMismatch(): void
    {
        $this->expectException(VerificationException::class);
        (new AkbankNestpayGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(['amount' => '1.00']),
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenPayloadEmpty(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
    }

    public function testQueryReadsPaidSale(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $this->assertSame(14990, $query->transactions[0]['amount'] ?? null);
    }

    public function testQueryRequiresApiCredentials(): void
    {
        $this->expectException(GatewayException::class);
        (new AkbankNestpayGateway($this->config()))->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testCancelPostsVoid(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('<Type>Void</Type>', (string) $this->history[0]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('<Type>Credit</Type>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<Total>149.90</Total>', (string) $this->history[1]['request']->getBody());
    }

    public function testPartialRefundSendsRequestedAmount(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 5000,
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('<Total>50.00</Total>', (string) $this->history[0]['request']->getBody());
    }

    public function testCapturePostsPostAuth(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Captured, $response->status);
        $this->assertStringContainsString('<Type>PostAuth</Type>', (string) $this->history[0]['request']->getBody());
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml('<CC5Response><Response>Error</Response><ProcReturnCode>99</ProcReturnCode><ErrMsg>Iade icin eslesen siparis bulunamadi</ErrMsg></CC5Response>'),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testCancelFailureThrows(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml('<CC5Response><Response>Error</Response><ProcReturnCode>99</ProcReturnCode><ErrMsg>Siparis bulunamadi</ErrMsg></CC5Response>'),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
    }

    public function testQueryAmountMismatchThrows(): void
    {
        $gateway = new AkbankNestpayGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 100,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function apiConfig(array $overrides = []): array
    {
        return $this->config($overrides + [
            'username' => 'api-user',
            'password' => 'api-pass',
        ]);
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedCallback(array $overrides = []): array
    {
        $payload = $overrides + [
            'clientid' => '100200300',
            'oid' => 'SIP-10045',
            'amount' => '149.90',
            'Response' => 'Approved',
            'ProcReturnCode' => '00',
            'mdStatus' => '1',
            'TransId' => '24321ABC',
            'AuthCode' => 'P12345',
            'HostRefNum' => '123456789012',
            'MaskedPan' => '5406***0000',
            'Instalment' => '1',
            'TranType' => 'Auth',
        ];
        $payload['HASH'] = (new NestPayHash())->generate($payload, 'test-store-key');

        return $payload;
    }

    private function queryXml(): string
    {
        return '<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode><OrderId>SIP-10045</OrderId><TransId>24321ABC</TransId><Extra><TRANS_STAT>S</TRANS_STAT><CAPTURE_AMT>149.90</CAPTURE_AMT><ORIG_TRANS_AMT>149.90</ORIG_TRANS_AMT><AUTH_CODE>P12345</AUTH_CODE><TRANS_ID>24321ABC</TRANS_ID><HOST_REF_NUM>123456789012</HOST_REF_NUM><CHARGE_TYPE_CD>S</CHARGE_TYPE_CD></Extra></CC5Response>';
    }

    private function approvedXml(): string
    {
        return '<CC5Response><OrderId>SIP-10045</OrderId><Response>Approved</Response><AuthCode>P12345</AuthCode><HostRefNum>123456789012</HostRefNum><ProcReturnCode>00</ProcReturnCode><TransId>24321ABC</TransId><ErrMsg></ErrMsg></CC5Response>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(AkbankNestpayGateway $gateway): array
    {
        $property = new \ReflectionProperty(\OmniPayment\Gateways\NestPay\NestPayGateway::class, 'endpoints');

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
