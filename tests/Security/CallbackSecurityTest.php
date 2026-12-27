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
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Support\Hash\NestPayHash;
use OmniPayment\Support\Hash\PayFlexHash;
use OmniPayment\Support\Http\HttpClient;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class CallbackSecurityTest extends TestCase
{
    private const PAN = '5521010140829928';
    private const CVV = '000';
    private const STORE_KEY = 'test-store-key';
    private const PASSWORD = '123456';

    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testNestPayRejectsMissingHash(): void
    {
        $payload = $this->signedNestPayCallback();
        unset($payload['HASH']);

        $this->expectException(VerificationException::class);
        $this->expectExceptionMessage('NestPay callback signature verification failed.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testNestPayRejectsTamperedAmountAfterSigning(): void
    {
        $payload = $this->signedNestPayCallback();
        $payload['amount'] = '1.00';

        $this->expectException(VerificationException::class);
        $this->expectExceptionMessage('NestPay callback signature verification failed.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testNestPayRejectsTamperedOrderIdAfterSigning(): void
    {
        $payload = $this->signedNestPayCallback();
        $payload['oid'] = 'SIP-TAMPERED';

        $this->expectException(VerificationException::class);
        (new AkbankNestpayGateway($this->nestpayConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testNestPayRejectsCallbackSignedWithWrongStoreKey(): void
    {
        $payload = $this->signedNestPayCallback();
        $payload['HASH'] = (new NestPayHash())->generate($payload, 'wrong-store-key');

        $this->expectException(VerificationException::class);
        $this->expectExceptionMessage('NestPay callback signature verification failed.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testPayFlexRejectsTamperedPurchAmount(): void
    {
        $payload = $this->signedPayFlexCallback();
        $payload['PurchAmount'] = '9.99';

        $this->expectException(VerificationException::class);
        (new VakifbankPayflexGateway($this->payflexConfig()))->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 109,
        ));
    }

    public function testPayFlexRejectsMissingHash(): void
    {
        $payload = $this->signedPayFlexCallback();
        unset($payload['Hash']);

        $this->expectException(VerificationException::class);
        $this->expectExceptionMessage('PayFlex 3D callback is missing [Hash].');
        (new VakifbankPayflexGateway($this->payflexConfig()))->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 109,
        ));
    }

    public function testIyzicoWebhookRejectsMissingSignature(): void
    {
        $this->expectException(VerificationException::class);
        $this->expectExceptionMessage('iyzico webhook signature is missing.');
        (new IyzicoGateway($this->iyzicoConfig()))->verifyWebhook([
            'iyziEventType' => 'API_AUTH',
            'paymentId' => '28157248',
            'paymentConversationId' => 'SIP-10045',
            'status' => 'SUCCESS',
        ]);
    }

    public function testInvalidMerchantCredentialsAreRejectedAtConstruction(): void
    {
        try {
            new AkbankNestpayGateway(['client_id' => '100200300']);
            $this->fail('Missing NestPay store_key must fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('store_key', $e->getMessage());
        }

        try {
            new VakifbankPayflexGateway([
                'merchant_id' => '000100000013506',
                'terminal_no' => 'VP000579',
            ]);
            $this->fail('Missing PayFlex password must fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('password', $e->getMessage());
        }

        $this->expectException(GatewayException::class);
        new IyzicoGateway(['api_key' => 'sandbox-api-key']);
    }

    public function testNestPayApiOperationsRequireUsernameAndPassword(): void
    {
        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('NestPay config [username] and [password] are required for API operations.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->query(new QueryRequest(
            orderId: 'SIP-10045',
        ));
    }

    public function testFailedPayFlexPaymentDoesNotLeakPanCvvOrPasswordInMessage(): void
    {
        $gateway = new VakifbankPayflexGateway($this->payflexConfig() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([
                new Response(200, [], '<VposResponse><ResultCode>0001</ResultCode><ResultDetail>Declined</ResultDetail></VposResponse>'),
            ]),
        ]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: 1050,
                card: new Card(self::PAN, '12', '2029', self::CVV),
                order: new Order('order-1001'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('Declined sale must fail.');
        } catch (PaymentException $e) {
            $encoded = $e->getMessage() . json_encode($e->context(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString(self::PAN, $e->getMessage());
            $this->assertStringNotContainsString(self::CVV, $e->getMessage());
            $this->assertStringNotContainsString(self::PASSWORD, $e->getMessage());
            $this->assertStringNotContainsString(self::PAN, $encoded);
            $this->assertStringNotContainsString(self::PASSWORD, $encoded);
        }
    }

    public function testNestPayInvalidHashMessageDoesNotContainStoreKey(): void
    {
        $payload = $this->signedNestPayCallback();
        $payload['HASH'] = 'invalid';
        $payload['Pan'] = self::PAN;
        $payload['cv2'] = self::CVV;

        try {
            (new AkbankNestpayGateway($this->nestpayConfig()))->verifyPaymentForm(new PaymentFormVerifyRequest(
                payload: $payload,
                orderId: 'SIP-10045',
                amount: 14990,
            ));
            $this->fail('Invalid hash must fail.');
        } catch (VerificationException $e) {
            $this->assertStringNotContainsString(self::STORE_KEY, $e->getMessage());
            $this->assertStringNotContainsString(self::PAN, $e->getMessage());
            $this->assertStringNotContainsString(self::CVV, $e->getMessage());
            $encodedContext = json_encode($e->context(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString(self::PAN, $encodedContext);
            $this->assertArrayNotHasKey('cv2', $e->context());
            $this->assertSame('[redacted]', $e->context()['Pan'] ?? null);
        }
    }

    public function testPayFlexInvalidHashContextOmitsPan(): void
    {
        $payload = $this->signedPayFlexCallback();
        $payload['Hash'] = 'invalid';

        try {
            (new VakifbankPayflexGateway($this->payflexConfig()))->verify(new VerifyRequest(
                payload: $payload,
                verifyEnrollmentRequestId: 'enroll-1',
                amount: 109,
            ));
            $this->fail('Invalid hash must fail.');
        } catch (VerificationException $e) {
            $this->assertStringNotContainsString(self::PASSWORD, $e->getMessage());
            $this->assertArrayNotHasKey('Pan', $e->context());
            $this->assertStringNotContainsString('4938410157705591', json_encode($e->context(), JSON_THROW_ON_ERROR));
        }
    }

    public function testReplayedNestPayCallbackIsAcceptedAgainBecauseSdkHasNoReplayStore(): void
    {
        $gateway = new AkbankNestpayGateway($this->nestpayApiConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->nestpayQueryXml()),
                new Response(200, [], $this->nestpayQueryXml()),
            ]),
        ]);
        $request = new PaymentFormVerifyRequest(
            payload: $this->signedNestPayCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        );

        $first = $gateway->verifyPaymentForm($request);
        $second = $gateway->verifyPaymentForm($request);

        $this->assertTrue($first->success);
        $this->assertTrue($second->success);
        $this->assertCount(2, $this->history);
    }

    public function testDuplicatePayFlexSaleSendsTwoIndependentRequests(): void
    {
        $gateway = new VakifbankPayflexGateway($this->payflexConfig() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([
                new Response(200, [], '<VposResponse><ResultCode>0000</ResultCode><TransactionId>tx-1</TransactionId></VposResponse>'),
                new Response(200, [], '<VposResponse><ResultCode>0000</ResultCode><TransactionId>tx-2</TransactionId></VposResponse>'),
            ]),
        ]);
        $request = new PaymentRequest(
            amount: 1050,
            card: new Card(self::PAN, '12', '2029', self::CVV),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
        );

        $first = $gateway->pay($request);
        $second = $gateway->pay($request);

        $this->assertTrue($first->success);
        $this->assertTrue($second->success);
        $this->assertCount(2, $this->history);
        $this->assertSame('tx-1', $first->transactionId);
        $this->assertSame('tx-2', $second->transactionId);
    }

    public function testDefaultHttpClientKeepsTlsVerificationEnabled(): void
    {
        $client = new HttpClient();
        $property = new ReflectionProperty(HttpClient::class, 'guzzle');
        $guzzle = $property->getValue($client);
        $this->assertInstanceOf(GuzzleClient::class, $guzzle);
        $verify = $guzzle->getConfig('verify');
        $this->assertTrue($verify);
    }

    /**
     * @return array<string, string>
     */
    private function signedNestPayCallback(): array
    {
        $payload = [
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
        $payload['HASH'] = (new NestPayHash())->generate($payload, self::STORE_KEY);

        return $payload;
    }

    /**
     * @return array<string, string>
     */
    private function signedPayFlexCallback(): array
    {
        $payload = [
            'MerchantId' => '000100000013506',
            'Status' => 'Y',
            'MdStatus' => '1',
            'Eci' => '05',
            'Cavv' => 'cavv-token',
            'VerifyEnrollmentRequestId' => 'enroll-1',
            'PurchCurrency' => '949',
            'PurchAmount' => '1.09',
            'Pan' => '4938410157705591',
        ];
        $payload['Hash'] = (new PayFlexHash('000100000013506', self::PASSWORD))->generate($payload);

        return $payload;
    }

    private function nestpayQueryXml(): string
    {
        return '<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode><OrderId>SIP-10045</OrderId><TransId>24321ABC</TransId><Extra><TRANS_STAT>S</TRANS_STAT><CAPTURE_AMT>149.90</CAPTURE_AMT><ORIG_TRANS_AMT>149.90</ORIG_TRANS_AMT><AUTH_CODE>P12345</AUTH_CODE><TRANS_ID>24321ABC</TRANS_ID><HOST_REF_NUM>123456789012</HOST_REF_NUM><CHARGE_TYPE_CD>S</CHARGE_TYPE_CD></Extra></CC5Response>';
    }

    /**
     * @return array<string, mixed>
     */
    private function nestpayConfig(): array
    {
        return [
            'client_id' => '100200300',
            'store_key' => self::STORE_KEY,
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function nestpayApiConfig(): array
    {
        return $this->nestpayConfig() + [
            'username' => 'api-user',
            'password' => 'api-pass',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payflexConfig(): array
    {
        return [
            'merchant_id' => '000100000013506',
            'password' => self::PASSWORD,
            'terminal_no' => 'VP000579',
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
