<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Albaraka;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Albaraka\AlbarakaGateway;
use OmniPayment\Gateways\PosNetV1\PosNetV1Gateway;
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
use OmniPayment\Support\Hash\PosNetV1Hash;
use PHPUnit\Framework\TestCase;

final class AlbarakaGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new AlbarakaGateway(['merchant_id' => '6700000001']);
    }

    public function testTestModeSelectsAlbarakaEndpoints(): void
    {
        $endpoints = $this->endpointsOf(new AlbarakaGateway($this->config()));

        $this->assertSame('albaraka', (new AlbarakaGateway($this->config()))->name());
        $this->assertSame('https://epostest.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc', $endpoints['api']);
        $this->assertSame('https://epostest.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx', $endpoints['gateway_3d']);
    }

    public function testLiveModeSelectsAlbarakaLiveEndpoints(): void
    {
        $endpoints = $this->endpointsOf(new AlbarakaGateway($this->config(['test_mode' => false])));

        $this->assertSame('https://epos.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc', $endpoints['api']);
        $this->assertSame('https://epos.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx', $endpoints['gateway_3d']);
    }

    public function testPaymentClientFactoryUsesAlbaraka(): void
    {
        $this->assertSame('albaraka', PaymentClient::make('albaraka', $this->config())->gateway()->name());
        $this->assertSame('albaraka', PaymentClient::albaraka($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormUsesOosWithoutCard(): void
    {
        $form = (new AlbarakaGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://epostest.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx', $form->action);
        $this->assertSame('1', $form->fields['UseOOS']);
        $this->assertSame('MerchantNo:TerminalNo:Amount', $form->fields['MacParams']);
        $this->assertArrayNotHasKey('CardNo', $form->fields);
        $this->assertSame(
            (new PosNetV1Hash())->formMac('6700000001', '67000001', '14990', '10,10,10,10,10,10,10,10'),
            $form->fields['Mac'],
        );
        $this->assertStringNotContainsString('10,10,10,10,10,10,10,10', $form->html);
    }

    public function testCreateThreeDFormSignsCardFields(): void
    {
        $form = (new AlbarakaGateway($this->config()))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));

        $this->assertSame('0', $form->fields['UseOOS']);
        $this->assertSame('5400637500005263', $form->fields['CardNo']);
        $this->assertSame('3012', $form->fields['ExpiredDate']);
        $this->assertSame('[redacted]', $form->raw['fields']['CardNo'] ?? null);
        $this->assertSame('[redacted]', $form->raw['fields']['Cvv'] ?? null);
    }

    public function testPayReturnsPendingHostedForm(): void
    {
        $response = (new AlbarakaGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('1', $response->raw['fields']['UseOOS'] ?? null);
    }

    public function testNonSecurePaySendsSaleJson(): void
    {
        $gateway = new AlbarakaGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([$this->json($this->approvedJson())]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame('REF1', $response->transactionId);
        $this->assertStringContainsString('/Sale', (string) $this->history[0]['request']->getUri());
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('"CardNo":"5400637500005263"', $body);
        $this->assertArrayNotHasKey('CardNo', $response->raw);
    }

    public function testVerifyProvisionsThenQueries(): void
    {
        $gateway = new AlbarakaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->approvedJson()),
                $this->json($this->inquiryJson()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: $this->signedCallback(),
            verifyEnrollmentRequestId: 'SIP10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertStringContainsString('/Sale', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/TransactionInquiry', (string) $this->history[1]['request']->getUri());
    }

    public function testVerifyRejectsInvalidMac(): void
    {
        $payload = $this->signedCallback();
        $payload['Mac'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new AlbarakaGateway($this->config()))->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormQueriesWhenPayloadIsEmpty(): void
    {
        $gateway = new AlbarakaGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->json($this->inquiryJson())]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
    }

    public function testQueryCancelRefundAndCapture(): void
    {
        $gateway = new AlbarakaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->inquiryJson()),
                $this->json($this->inquiryJson()),
                $this->json($this->approvedJson()),
                $this->json($this->inquiryJson()),
                $this->json($this->inquiryJson()),
                $this->json($this->approvedJson()),
                $this->json($this->inquiryJson()),
                $this->json($this->approvedJson()),
            ]),
        ]);

        $this->assertTrue($gateway->query(new QueryRequest(orderId: 'SIP10045', amount: 14990))->success);
        $this->assertSame(TransactionStatus::Cancelled, $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Refunded, $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Captured, $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP10045', amount: 14990))->status);
        $this->assertStringContainsString('/Reverse', (string) $this->history[2]['request']->getUri());
        $this->assertStringContainsString('/Return', (string) $this->history[5]['request']->getUri());
        $this->assertStringContainsString('/Capture', (string) $this->history[7]['request']->getUri());
    }

    public function testPartialRefundAndPreAuthForm(): void
    {
        $gateway = new AlbarakaGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ]), [
            'guzzle' => $this->guzzle([
                $this->json($this->inquiryJson()),
                $this->json($this->approvedJson()),
            ]),
        ]);

        $preAuth = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            order: new Order('SIP10045'),
        ));
        $this->assertSame('Auth', $preAuth->raw['fields']['TransactionType'] ?? null);

        $refund = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP10045',
            amount: 5000,
        ));
        $this->assertTrue($refund->success);
        $this->assertStringContainsString('"Amount":5000', (string) $this->history[1]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '6700000001',
            'terminal_id' => '67000001',
            'posnet_id' => '1010000000000001',
            'enc_key' => '10,10,10,10,10,10,10,10',
            'test_mode' => true,
        ];
    }

    private function card(): Card
    {
        return new Card('5400637500005263', '12', '30', '111', 'TEST USER');
    }

    /**
     * @return array<string, string>
     */
    private function signedCallback(): array
    {
        $payload = [
            'MdStatus' => '1',
            'SecureTransactionId' => 'SEC1',
            'CAVV' => 'CAVV1',
            'ECI' => '05',
            'MD' => 'MD1',
            'MacParams' => 'MdStatus:SecureTransactionId:CAVV:ECI',
        ];
        $payload['Mac'] = (new PosNetV1Hash())->fromParams($payload, $payload['MacParams'], '10,10,10,10,10,10,10,10');

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function approvedJson(): array
    {
        return [
            'ServiceResponseData' => ['ResponseCode' => '00', 'ResponseDescription' => 'OK'],
            'AuthCode' => '123456',
            'ReferenceCode' => 'REF1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inquiryJson(): array
    {
        return [
            'ServiceResponseData' => ['ResponseCode' => '0000', 'ResponseDescription' => 'OK'],
            'TransactionData' => [[
                'OrderId' => 'TDS_000000000000SIP10045',
                'Amount' => 14990,
                'CurrencyCode' => 'TL',
                'AuthCode' => '123456',
                'ReferenceCode' => 'REF1',
                'TransactionType' => 'Sale',
                'TransactionStatus' => '1',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(AlbarakaGateway $gateway): array
    {
        $property = new \ReflectionProperty(PosNetV1Gateway::class, 'endpoints');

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
