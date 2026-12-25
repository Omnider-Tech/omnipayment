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
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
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
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/Default.aspx', $endpoints['gateway_3d']);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx', $endpoints['api']);
    }

    public function testLiveModeSelectsQnbLiveEndpoints(): void
    {
        $gateway = new QnbPayforGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://vpos.qnb.com.tr/Gateway/3DHost.aspx', $endpoints['payment']);
        $this->assertSame('https://vpos.qnb.com.tr/Gateway/Default.aspx', $endpoints['gateway_3d']);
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

    public function testCreateThreeDFormUsesClassicModelAndCard(): void
    {
        $form = (new QnbPayforGateway($this->config()))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('SIP-10045', $form->verifyEnrollmentRequestId);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/Default.aspx', $form->acsUrl);
        $this->assertSame('3DModel', $form->fields['SecureType']);
        $this->assertSame('4155650100416111', $form->fields['Pan']);
        $this->assertSame('0128', $form->fields['Expiry']);
        $this->assertSame('123', $form->fields['Cvv2']);
        $this->assertSame((new PayForHash())->generateForm($form->fields, 'test-merchant-pass'), $form->fields['Hash']);
        $this->assertSame('[redacted]', $form->raw['fields']['Pan'] ?? null);
        $this->assertSame('[redacted]', $form->raw['fields']['Cvv2'] ?? null);
    }

    public function testCreateThreeDFormUsesThreeDPayWhenConfigured(): void
    {
        $form = (new QnbPayforGateway($this->config(['secure_type' => '3DPay'])))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertSame('3DPay', $form->fields['SecureType']);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/Default.aspx', $form->acsUrl);
    }

    public function testPayWithCardReturnsClassicThreeDForm(): void
    {
        $response = (new QnbPayforGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP-10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('3DModel', $response->raw['fields']['SecureType'] ?? null);
        $this->assertSame('[redacted]', $response->raw['fields']['Pan'] ?? null);
        $this->assertSame('https://vpostest.qnb.com.tr/Gateway/Default.aspx', $response->raw['action'] ?? null);
    }

    public function testNonSecurePaySendsAuthXml(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<SecureType>NonSecure</SecureType>', $body);
        $this->assertStringContainsString('<TxnType>Auth</TxnType>', $body);
        $this->assertStringContainsString('<Pan>4155650100416111</Pan>', $body);
        $this->assertStringContainsString('<Expiry>0128</Expiry>', $body);
        $this->assertStringContainsString('<Cvv2>123</Cvv2>', $body);
        $this->assertStringContainsString('<InstallmentCount>3</InstallmentCount>', $body);
        $this->assertStringContainsString('<MOTO>0</MOTO>', $body);
        $this->assertArrayNotHasKey('Pan', $response->raw);
    }

    public function testVerifyClassicThreeDProvisionsThenQueries(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: $this->signedClassicCallback(),
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertSame('SIP-10045', $response->mpiTransactionId);
        $provision = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<SecureType>3DModelPayment</SecureType>', $provision);
        $this->assertStringContainsString('<RequestGuid>GUID-1</RequestGuid>', $provision);
        $this->assertStringContainsString('<TxnType>OrderInquiry</TxnType>', (string) $this->history[1]['request']->getBody());
    }

    public function testVerifyThreeDPayQueriesWithoutProvision(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(['secure_type' => '3DPay']), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: $this->signedCallback(['SecureType' => '3DPay']),
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertCount(1, $this->history);
        $this->assertStringContainsString('<TxnType>OrderInquiry</TxnType>', (string) $this->history[0]['request']->getBody());
    }

    public function testVerifyPaymentFormProvisionsClassicThreeDCallback(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedClassicCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertStringContainsString('<SecureType>3DModelPayment</SecureType>', (string) $this->history[0]['request']->getBody());
    }

    public function testQueryDetailedMapsOrderHistory(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->historyXml()),
            ]),
        ]);

        $response = $gateway->queryDetailed(new QueryDetailedRequest(orderId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame('refunded', $response->status);
        $this->assertSame(14990, $response->transactionAmount);
        $this->assertSame(5000, $response->refundTransactionAmount);
        $this->assertSame(9990, $response->netTransactionAmount);
        $this->assertSame('REF-1', $response->refunds[0]['referenceNumber'] ?? null);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<SecureType>Report</SecureType>', $body);
        $this->assertStringContainsString('<TxnType>TxnHistory</TxnType>', $body);
        $this->assertStringContainsString('<OrderId>SIP-10045</OrderId>', $body);
    }

    public function testQueryDetailedReadsJsonHistory(): void
    {
        $gateway = new QnbPayforGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], $this->historyJson()),
            ]),
        ]);

        $response = $gateway->queryDetailed(new QueryDetailedRequest(orderId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertSame(14990, $response->transactionAmount);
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

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedClassicCallback(array $overrides = []): array
    {
        return $this->signedCallback($overrides + [
            'ProcReturnCode' => 'V033',
            'AuthCode' => '',
            'SecureType' => '3DModel',
            'RequestGuid' => 'GUID-1',
            '3DStatus' => '1',
        ]);
    }

    private function card(): Card
    {
        return new Card('4155650100416111', '01', '28', '123');
    }

    private function queryXml(): string
    {
        return '<PayforResponse><ProcReturnCode>00</ProcReturnCode><OrderId>SIP-10045</OrderId><TxnType>Auth</TxnType><TxnResult>Success</TxnResult><PurchAmount>149.9</PurchAmount><AuthCode>P12345</AuthCode><HostRefNum>123456789012</HostRefNum><IsVoided>false</IsVoided><IsRefunded>false</IsRefunded></PayforResponse>';
    }

    private function historyXml(): string
    {
        return '<PayforResponse><PaymentRequestExtended>'
            . '<PaymentRequest><TxnType>Auth</TxnType><PurchAmount>149.9</PurchAmount><ProcReturnCode>00</ProcReturnCode><HostRefNum>123456789012</HostRefNum><InsertDatetime>20260101120000</InsertDatetime></PaymentRequest>'
            . '<PaymentRequest><TxnType>Refund</TxnType><PurchAmount>50</PurchAmount><ProcReturnCode>00</ProcReturnCode><HostRefNum>REF-1</HostRefNum><InsertDatetime>20260102120000</InsertDatetime></PaymentRequest>'
            . '</PaymentRequestExtended></PayforResponse>';
    }

    private function historyJson(): string
    {
        return '{"PaymentRequestExtended":[{"PaymentRequest":{"TxnType":"Auth","PurchAmount":"149.9","ProcReturnCode":"00","HostRefNum":"123456789012","InsertDatetime":"20260101120000"}}]}';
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
