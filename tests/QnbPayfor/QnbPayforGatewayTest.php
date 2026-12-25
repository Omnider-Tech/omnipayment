<?php

declare(strict_types=1);

namespace OmniPayment\Tests\QnbPayfor;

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
use OmniPayment\Gateways\PayFor\PayForCurrency;
use OmniPayment\Gateways\QnbPayfor\QnbPayforGateway;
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
use OmniPayment\Support\Hash\PayForHash;
use PHPUnit\Framework\TestCase;

final class QnbPayforGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new QnbPayforGateway([
            'merchant_id' => '085300000009704',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new QnbPayforGateway($this->config([
            'payment_url' => 'http://vpostest.qnb.com.tr/Gateway/3DHost.aspx',
        ]));
    }

    public function testTestModeSelectsQnbTestEndpoints(): void
    {
        $gateway = new QnbPayforGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('qnb_payfor', $gateway->name());
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/3DHost.aspx', $endpoints['payment']);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx', $endpoints['api']);
    }

    public function testLiveModeSelectsQnbLiveEndpoints(): void
    {
        $gateway = new QnbPayforGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://vpos.qnb.com.tr/Gateway/3DHost.aspx', $endpoints['payment']);
        $this->assertSame('https://vpos.qnb.com.tr/Gateway/XMLGate.aspx', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesQnbPayfor(): void
    {
        $client = PaymentClient::make('qnb_payfor', $this->config());

        $this->assertSame('qnb_payfor', $client->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::qnbPayfor($this->config())->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::qnbNestpay([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ])->gateway()->name());
    }

    public function testCreatePaymentFormSignsHostingFieldsWithoutCardOrPassword(): void
    {
        $form = (new QnbPayforGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/3DHost.aspx', $form->action);
        $this->assertSame('SIP-10045', $form->fields['OrderId']);
        $this->assertSame('3DHost', $form->fields['SecureType']);
        $this->assertSame('Auth', $form->fields['TxnType']);
        $this->assertSame('149.9', $form->fields['PurchAmount']);
        $this->assertSame('949', $form->fields['Currency']);
        $this->assertSame('5', $form->fields['MbrId']);
        $this->assertArrayNotHasKey('merchant_pass', $form->fields);
        $this->assertArrayNotHasKey('UserPass', $form->fields);
        $this->assertArrayNotHasKey('Pan', $form->fields);
        $this->assertSame((new PayForHash())->generateForm($form->fields, 'test-merchant-pass'), $form->fields['Hash']);
        $this->assertStringNotContainsString('test-merchant-pass', $form->html);
    }

    public function testCreatePaymentFormSendsUsdCurrencyCode(): void
    {
        $form = (new QnbPayforGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: PayForCurrency::Usd->value,
        ));

        $this->assertSame('840', $form->fields['Currency']);
    }

    public function testCreatePaymentFormMapsTlAliasToTry(): void
    {
        $form = (new QnbPayforGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));

        $this->assertSame('949', $form->fields['Currency']);
    }

    public function testCreatePaymentFormSendsRubCurrencyCode(): void
    {
        $form = (new QnbPayforGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-RUB'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: PayForCurrency::Rub->value,
        ));

        $this->assertSame('643', $form->fields['Currency']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        (new QnbPayforGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new QnbPayforGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('3', $response->raw['fields']['InstallmentCount'] ?? null);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new QnbPayforGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testPreAuthBuildsPreAuthForm(): void
    {
        $response = (new QnbPayforGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->preAuth(new PreAuthRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('PreAuth', $response->raw['fields']['TxnType'] ?? null);
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        $this->assertSame('P12345', $response->authCode);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TxnType>OrderInquiry</TxnType>', $body);
        $this->assertStringContainsString('<OrgOrderId>SIP-10045</OrgOrderId>', $body);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx', (string) $this->history[0]['request']->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['ResponseHash'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new QnbPayforGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedCallback(): void
    {
        $response = (new QnbPayforGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'ProcReturnCode' => 'MR15',
                '3DStatus' => '-1',
                'ErrMsg' => '3D Secure Authorize Error',
            ]),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
        $this->assertSame('MR15', $response->resultCode);
    }

    public function testVerifyPaymentFormRejectsAmountMismatch(): void
    {
        $this->expectException(VerificationException::class);
        (new QnbPayforGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(['PurchAmount' => '1']),
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenPayloadEmpty(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        (new QnbPayforGateway($this->config()))->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testCancelPostsVoid(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('<TxnType>Void</TxnType>', (string) $this->history[0]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        $this->assertStringContainsString('<TxnType>Refund</TxnType>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<PurchAmount>149.9</PurchAmount>', (string) $this->history[1]['request']->getBody());
    }

    public function testPartialRefundSendsRequestedAmount(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        $this->assertStringContainsString('<PurchAmount>50</PurchAmount>', (string) $this->history[0]['request']->getBody());
    }

    public function testCapturePostsPostAuth(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
        $this->assertStringContainsString('<TxnType>PostAuth</TxnType>', (string) $this->history[0]['request']->getBody());
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml('<PayforResponse><ProcReturnCode>V013</ProcReturnCode><ErrMsg>Seçili İşlem Bulunamadı!</ErrMsg></PayforResponse>'),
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
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml('<PayforResponse><ProcReturnCode>V013</ProcReturnCode><ErrMsg>Seçili İşlem Bulunamadı!</ErrMsg></PayforResponse>'),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
    }

    public function testQueryAmountMismatchThrows(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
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
            'merchant_id' => '085300000009704',
            'user_code' => 'api-user',
            'merchant_pass' => 'test-merchant-pass',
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
            'user_pass' => 'api-pass',
        ]);
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedCallback(array $overrides = []): array
    {
        $payload = $overrides + [
            'MerchantID' => '085300000009704',
            'OrderId' => 'SIP-10045',
            'PurchAmount' => '149.9',
            'ProcReturnCode' => '00',
            '3DStatus' => '1',
            'AuthCode' => 'P12345',
            'HostRefNum' => '123456789012',
            'CardMask' => '415565******6111',
            'InstallmentCount' => '0',
            'TxnType' => 'Auth',
            'ResponseRnd' => 'PF1',
        ];
        $payload['ResponseHash'] = (new PayForHash())->generateCallback(
            '085300000009704',
            'test-merchant-pass',
            $payload['OrderId'],
            $payload['AuthCode'],
            $payload['ProcReturnCode'],
            $payload['3DStatus'],
            $payload['ResponseRnd'],
            'api-user',
        );

        return $payload;
    }

    private function queryXml(): string
    {
        return '<PayforResponse><ProcReturnCode>00</ProcReturnCode><OrderId>SIP-10045</OrderId><TxnType>Auth</TxnType><TxnResult>Success</TxnResult><PurchAmount>149.9</PurchAmount><AuthCode>P12345</AuthCode><HostRefNum>123456789012</HostRefNum><IsVoided>false</IsVoided><IsRefunded>false</IsRefunded></PayforResponse>';
    }

    private function approvedXml(): string
    {
        return '<PayforResponse><OrderId>SIP-10045</OrderId><AuthCode>P12345</AuthCode><HostRefNum>123456789012</HostRefNum><ProcReturnCode>00</ProcReturnCode><ErrMsg></ErrMsg></PayforResponse>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(QnbPayforGateway $gateway): array
    {
        $property = new \ReflectionProperty(\OmniPayment\Gateways\PayFor\PayForGateway::class, 'endpoints');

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
