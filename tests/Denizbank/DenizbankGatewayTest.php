<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Denizbank;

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
use OmniPayment\Gateways\Denizbank\DenizbankCurrency;
use OmniPayment\Gateways\Denizbank\DenizbankGateway;
use OmniPayment\Models\Card;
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
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\InterPosHash;
use PHPUnit\Framework\TestCase;

final class DenizbankGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new DenizbankGateway([
            'merchant_id' => '3123',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new DenizbankGateway($this->config([
            'payment_url' => 'http://test.inter-vpos.com.tr/mpi/3DHost.aspx',
        ]));
    }

    public function testTestModeSelectsInterPosTestEndpoints(): void
    {
        $gateway = new DenizbankGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('denizbank', $gateway->name());
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/3DHost.aspx', $endpoints['payment']);
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/Default.aspx', $endpoints['gateway_3d']);
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/Default.aspx', $endpoints['api']);
    }

    public function testLiveModeSelectsInterPosLiveEndpoints(): void
    {
        $gateway = new DenizbankGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://inter-vpos.com.tr/mpi/3DHost.aspx', $endpoints['payment']);
        $this->assertSame('https://inter-vpos.com.tr/mpi/Default.aspx', $endpoints['gateway_3d']);
        $this->assertSame('https://inter-vpos.com.tr/mpi/Default.aspx', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesDenizbank(): void
    {
        $client = PaymentClient::make('denizbank', $this->config());

        $this->assertSame('denizbank', $client->gateway()->name());
        $this->assertSame('denizbank', PaymentClient::denizbank($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormSignsHostingFieldsWithoutCardOrPassword(): void
    {
        $form = (new DenizbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://test.inter-vpos.com.tr/mpi/3DHost.aspx', $form->action);
        $this->assertSame('SIP-10045', $form->fields['OrderId']);
        $this->assertSame('3DHost', $form->fields['SecureType']);
        $this->assertSame('Auth', $form->fields['TxnType']);
        $this->assertSame('149.90', $form->fields['PurchAmount']);
        $this->assertSame('949', $form->fields['Currency']);
        $this->assertSame('3123', $form->fields['ShopCode']);
        $this->assertSame('', $form->fields['InstallmentCount']);
        $this->assertArrayNotHasKey('merchant_pass', $form->fields);
        $this->assertArrayNotHasKey('UserPass', $form->fields);
        $this->assertArrayNotHasKey('Pan', $form->fields);
        $this->assertSame((new InterPosHash())->generateForm($form->fields, 'test-merchant-pass'), $form->fields['Hash']);
        $this->assertStringNotContainsString('test-merchant-pass', $form->html);
    }

    public function testCreatePaymentFormSendsUsdCurrencyCode(): void
    {
        $form = (new DenizbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: DenizbankCurrency::Usd->value,
        ));

        $this->assertSame('840', $form->fields['Currency']);
    }

    public function testCreatePaymentFormMapsTlAliasToTry(): void
    {
        $form = (new DenizbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));

        $this->assertSame('949', $form->fields['Currency']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        (new DenizbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new DenizbankGateway($this->config([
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
        (new DenizbankGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testPreAuthBuildsPreAuthForm(): void
    {
        $response = (new DenizbankGateway($this->config([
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
        $form = (new DenizbankGateway($this->config()))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('SIP-10045', $form->verifyEnrollmentRequestId);
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/Default.aspx', $form->acsUrl);
        $this->assertSame('3DModel', $form->fields['SecureType']);
        $this->assertSame('4155650100416111', $form->fields['Pan']);
        $this->assertSame('0128', $form->fields['Expiry']);
        $this->assertSame('123', $form->fields['Cvv2']);
        $this->assertSame('0', $form->fields['CardType']);
        $this->assertSame((new InterPosHash())->generateForm($form->fields, 'test-merchant-pass'), $form->fields['Hash']);
        $this->assertSame('[redacted]', $form->raw['fields']['Pan'] ?? null);
        $this->assertSame('[redacted]', $form->raw['fields']['Cvv2'] ?? null);
    }

    public function testCreateThreeDFormUsesThreeDPayWhenConfigured(): void
    {
        $form = (new DenizbankGateway($this->config(['secure_type' => '3DPay'])))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertSame('3DPay', $form->fields['SecureType']);
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/Default.aspx', $form->acsUrl);
    }

    public function testPayWithCardReturnsClassicThreeDForm(): void
    {
        $response = (new DenizbankGateway($this->config([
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
        $this->assertSame('https://test.inter-vpos.com.tr/mpi/Default.aspx', $response->raw['action'] ?? null);
    }

    public function testNonSecurePaySendsAuthForm(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->text($this->approvedBody()),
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
        $this->assertStringContainsString('SecureType=NonSecure', $body);
        $this->assertStringContainsString('TxnType=Auth', $body);
        $this->assertStringContainsString('Pan=4155650100416111', $body);
        $this->assertStringContainsString('Expiry=0128', $body);
        $this->assertStringContainsString('Cvv2=123', $body);
        $this->assertStringContainsString('InstallmentCount=3', $body);
        $this->assertStringContainsString('MOTO=0', $body);
        $this->assertArrayNotHasKey('Pan', $response->raw);
    }

    public function testVerifyClassicThreeDProvisionsThenQueries(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->approvedBody()),
                $this->text($this->queryBody()),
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
        $this->assertStringContainsString('SecureType=NonSecure', $provision);
        $this->assertStringContainsString('TxnType=Auth', $provision);
        $this->assertStringContainsString('MD=MD-1', $provision);
        $this->assertStringContainsString('Eci=05', $provision);
        $this->assertStringContainsString('TxnType=StatusHistory', (string) $this->history[1]['request']->getBody());
    }

    public function testVerifyThreeDPayQueriesWithoutProvision(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(['secure_type' => '3DPay']), [
            'guzzle' => $this->guzzle([
                $this->text($this->queryBody()),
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
        $this->assertStringContainsString('TxnType=StatusHistory', (string) $this->history[0]['request']->getBody());
    }

    public function testVerifyPaymentFormProvisionsClassicThreeDCallback(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->approvedBody()),
                $this->text($this->queryBody()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedClassicCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['HASH'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new DenizbankGateway($this->apiConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormQueriesWhenPayloadIsEmpty(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->queryBody()),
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

    public function testQueryCancelRefundAndCapture(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->queryBody()),
                $this->text($this->approvedBody()),
                $this->text($this->queryBody()),
                $this->text($this->approvedBody()),
                $this->text($this->approvedBody()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(orderId: 'SIP-10045', amount: 14990));
        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);
        $this->assertStringContainsString('TxnType=Void', (string) $this->history[1]['request']->getBody());

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP-10045'));
        $this->assertTrue($refund->success);
        $this->assertSame(TransactionStatus::Refunded, $refund->status);
        $this->assertStringContainsString('TxnType=Refund', (string) $this->history[3]['request']->getBody());
        $this->assertStringContainsString('PurchAmount=149.90', (string) $this->history[3]['request']->getBody());

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP-10045', amount: 14990));
        $this->assertTrue($capture->success);
        $this->assertSame(TransactionStatus::Captured, $capture->status);
        $this->assertStringContainsString('TxnType=PostAuth', (string) $this->history[4]['request']->getBody());
    }

    public function testPartialRefundSendsAmount(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->approvedBody()),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 5000,
        ));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('PurchAmount=50.00', (string) $this->history[0]['request']->getBody());
    }

    public function testQueryRejectsAmountMismatch(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text($this->queryBody()),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 100,
        ));
    }

    public function testApiOperationsRequireUserPass(): void
    {
        $this->expectException(GatewayException::class);
        (new DenizbankGateway($this->config()))->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testCancelFailureThrows(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text('ProcReturnCode=99;;ErrorMessage=Void failed;;OrderId=SIP-10045'),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new DenizbankGateway($this->apiConfig(), [
            'guzzle' => $this->guzzle([
                $this->text('ProcReturnCode=99;;ErrorMessage=Refund failed;;OrderId=SIP-10045'),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '3123',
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
            'ShopCode' => '3123',
            'OrderId' => 'SIP-10045',
            'PurchAmount' => '149.90',
            'ProcReturnCode' => '00',
            '3DStatus' => '1',
            'AuthCode' => 'P12345',
            'HostRefNum' => '123456789012',
            'Pan' => '415565******6111',
            'InstallmentCount' => '',
            'TxnType' => 'Auth',
            'SecureType' => '3DHost',
            'Eci' => '05',
        ];
        $payload['HASHPARAMS'] = 'ShopCode:OrderId:PurchAmount:ProcReturnCode:3DStatus:';
        $payload['HASH'] = (new InterPosHash())->generateCallback($payload, 'test-merchant-pass');

        return $payload;
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedClassicCallback(array $overrides = []): array
    {
        return $this->signedCallback($overrides + [
            'ProcReturnCode' => '',
            'AuthCode' => '',
            'SecureType' => '3DModel',
            'MD' => 'MD-1',
            'PayerTxnId' => 'TXN-1',
            'PayerAuthenticationCode' => 'CAVV-1',
            '3DStatus' => '1',
        ]);
    }

    private function card(): Card
    {
        return new Card('4155650100416111', '01', '28', '123');
    }

    private function queryBody(): string
    {
        return 'ProcReturnCode=00;;OrderId=SIP-10045;;TxnType=Auth;;PurchAmount=149.90;;AuthCode=P12345;;HostRefNum=123456789012;;TransId=TX-1;;VoidDate=;;RefundedAmount=0';
    }

    private function approvedBody(): string
    {
        return 'ProcReturnCode=00;;OrderId=SIP-10045;;AuthCode=P12345;;HostRefNum=123456789012;;TransId=TX-1;;ErrorMessage=';
    }

    private function text(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/plain'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(DenizbankGateway $gateway): array
    {
        $property = new \ReflectionProperty(DenizbankGateway::class, 'endpoints');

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
