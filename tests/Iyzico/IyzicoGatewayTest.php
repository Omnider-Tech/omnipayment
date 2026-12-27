<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Iyzico;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Iyzico\IyzicoCurrency;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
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
use OmniPayment\Support\Hash\IyzicoHash;
use PHPUnit\Framework\TestCase;

final class IyzicoGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresApiCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new IyzicoGateway([
            'api_key' => 'sandbox-api',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new IyzicoGateway($this->config([
            'api_base_url' => 'http://sandbox-api.iyzipay.com',
        ]));
    }

    public function testTestModeSelectsIyzicoSandboxEndpoint(): void
    {
        $gateway = new IyzicoGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('iyzico', $gateway->name());
        $this->assertSame('https://sandbox-api.iyzipay.com', $endpoints['api']);
    }

    public function testLiveModeSelectsIyzicoLiveEndpoint(): void
    {
        $gateway = new IyzicoGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://api.iyzipay.com', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesIyzico(): void
    {
        $client = PaymentClient::make('iyzico', $this->config());

        $this->assertSame('iyzico', $client->gateway()->name());
        $this->assertSame('iyzico', PaymentClient::iyzico($this->config())->gateway()->name());
    }

    public function testVerifyWebhookAcceptsDirectHppAndSubscriptionSignatures(): void
    {
        $client = PaymentClient::iyzico($this->config(['merchant_id' => '3404590']));
        $hash = new IyzicoHash();

        $direct = [
            'iyziEventType' => 'API_AUTH',
            'paymentId' => '28157248',
            'paymentConversationId' => 'SIP-10045',
            'status' => 'SUCCESS',
        ];
        $verified = $client->verifyWebhook($direct, [
            'X-IYZ-SIGNATURE-V3' => strtoupper($hash->webhookSignature($direct, 'test-secret-key')),
        ]);
        $this->assertSame('SUCCESS', $verified['status']);

        $hpp = [
            'iyziEventType' => 'CHECKOUT_FORM_AUTH',
            'iyziPaymentId' => '28157797',
            'token' => 'token-1',
            'paymentConversationId' => 'SIP-10045',
            'status' => 'SUCCESS',
        ];
        $this->assertSame('token-1', $client->verifyWebhook($hpp, [
            'x-iyz-signature-v3' => $hash->webhookSignature($hpp, 'test-secret-key'),
        ])['token']);

        $subscription = [
            'iyziEventType' => 'subscription.order.success',
            'subscriptionReferenceCode' => 'sub-1',
            'orderReferenceCode' => 'order-1',
            'customerReferenceCode' => 'cust-1',
        ];
        $this->assertSame('sub-1', $client->verifyWebhook($subscription, [
            'X-IYZ-SIGNATURE-V3' => $hash->webhookSignature($subscription, 'test-secret-key', '3404590'),
        ])['subscriptionReferenceCode']);
    }

    public function testVerifyWebhookRejectsInvalidSignature(): void
    {
        $gateway = new IyzicoGateway($this->config());
        $this->expectException(VerificationException::class);
        $gateway->verifyWebhook([
            'iyziEventType' => 'API_AUTH',
            'paymentId' => '28157248',
            'paymentConversationId' => 'SIP-10045',
            'status' => 'SUCCESS',
        ], ['X-IYZ-SIGNATURE-V3' => 'invalid']);
    }

    public function testCreatePaymentFormInitializesCheckoutWithoutCardOrSecret(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://sandbox-api.iyzipay.com/checkoutform/token-1', $form->action);
        $this->assertSame('token-1', $form->fields['token']);
        $this->assertSame('SIP-10045', $form->orderId);
        $this->assertStringContainsString('iyziInit', $form->html);
        $this->assertStringNotContainsString('test-secret-key', $form->html);
        $this->assertArrayNotHasKey('secret_key', $form->fields);
        $this->assertArrayNotHasKey('cardNumber', $form->fields);

        $request = $this->history[0]['request'];
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/auth/ecom', (string) $request->getUri());
        $this->assertStringStartsWith('IYZWSv2 ', $request->getHeaderLine('Authorization'));
        $body = json_decode((string) $request->getBody(), true);
        $this->assertIsArray($body);
        $this->assertSame('149.90', $body['price']);
        $this->assertSame('TRY', $body['currency']);
        $this->assertSame('SIP-10045', $body['basketId']);
        $this->assertSame('https://www.store.com/success', $body['callbackUrl']);
        $this->assertArrayNotHasKey('paymentCard', $body);
    }

    public function testCreatePaymentFormRejectsInvalidInitializeSignature(): void
    {
        $payload = $this->initializeResponse();
        $payload['signature'] = 'invalid';

        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($payload),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
    }

    public function testCreatePaymentFormRequiresBuyer(): void
    {
        $this->expectException(PaymentException::class);
        (new IyzicoGateway($this->config(['buyer' => []])))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $gateway = new IyzicoGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ]), [
            'guzzle' => $this->guzzle([
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('token-1', $response->raw['token'] ?? null);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrl(): void
    {
        $this->expectException(PaymentException::class);
        (new IyzicoGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testPreAuthInitializesPreAuthCheckout(): void
    {
        $gateway = new IyzicoGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ]), [
            'guzzle' => $this->guzzle([
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $response = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame(
            'https://sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/preauth/ecom',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testVerifyPaymentFormConfirmsApprovedCallback(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->retrieveResponse()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1', 'status' => 'success'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('24478123', $response->transactionId);
        $this->assertSame('930115', $response->authCode);
        $this->assertSame(
            'https://sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/auth/ecom/detail',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testVerifyPaymentFormRejectsMissingSignature(): void
    {
        $payload = $this->retrieveResponse();
        unset($payload['signature']);

        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($payload),
            ]),
        ]);

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormRejectsInvalidSignature(): void
    {
        $payload = $this->retrieveResponse();
        $payload['signature'] = 'invalid';

        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($payload),
            ]),
        ]);

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedPayment(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->retrieveResponse('FAILURE')),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
    }

    public function testVerifyPaymentFormAcceptsInstallmentPaidPriceAboveBasket(): void
    {
        $payload = $this->retrieveResponse();
        $payload['paidPrice'] = 164.90;
        $payload['installment'] = 3;
        $payload['signature'] = (new IyzicoHash())->responseSignature([
            $payload['paymentStatus'],
            $payload['paymentId'],
            $payload['currency'],
            $payload['basketId'],
            $payload['conversationId'],
            '164.9',
            '149.9',
            $payload['token'],
        ], 'test-secret-key');

        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($payload),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame(3, $response->installment);
        $this->assertSame(1500, $response->surchargeAmount);
        $this->assertSame(16490, $response->vftAmount);
        $this->assertSame(16490, $response->raw['paidAmount'] ?? null);
    }

    public function testVerifyPaymentFormRejectsBasketPriceMismatch(): void
    {
        $payload = $this->retrieveResponse();
        $payload['price'] = 99.90;
        $payload['signature'] = (new IyzicoHash())->responseSignature([
            $payload['paymentStatus'],
            $payload['paymentId'],
            $payload['currency'],
            $payload['basketId'],
            $payload['conversationId'],
            '149.9',
            '99.9',
            $payload['token'],
        ], 'test-secret-key');

        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($payload),
            ]),
        ]);

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['token' => 'token-1'],
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenCallbackMissing(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->detailResponse()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/detail', (string) $this->history[0]['request']->getUri());
    }

    public function testQueryReadsPaymentDetail(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->detailResponse()),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertSame('24478123', $response->transactions[0]['transactionid'] ?? null);
    }

    public function testQueryAmountMismatchThrows(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->detailResponse()),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 100,
        ));
    }

    public function testCancelRefundAndCaptureUsePaymentId(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => 'SIP-10045']),
                $this->json($this->detailResponse()),
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => 'SIP-10045', 'price' => 149.90]),
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => 'SIP-10045', 'price' => 50]),
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => 'SIP-10045']),
            ]),
        ]);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: '24478123'));
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);

        $refund = $gateway->refund(new RefundRequest(
            referenceTransactionId: '24478123',
        ));
        $this->assertTrue($refund->success);
        $this->assertSame(TransactionStatus::Refunded, $refund->status);

        $partial = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: '24478123',
            amount: 5000,
        ));
        $this->assertTrue($partial->success);

        $capture = $gateway->capture(new CaptureRequest(
            referenceTransactionId: '24478123',
            amount: 14990,
        ));
        $this->assertTrue($capture->success);
        $this->assertSame(TransactionStatus::Captured, $capture->status);

        $this->assertSame('https://sandbox-api.iyzipay.com/payment/cancel', (string) $this->history[0]['request']->getUri());
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/detail', (string) $this->history[1]['request']->getUri());
        $this->assertSame('https://sandbox-api.iyzipay.com/v2/payment/refund', (string) $this->history[2]['request']->getUri());
        $this->assertSame('https://sandbox-api.iyzipay.com/v2/payment/refund', (string) $this->history[3]['request']->getUri());
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/postauth', (string) $this->history[4]['request']->getUri());
    }

    public function testCaptureWithZeroAmountUsesQueriedSaleAmount(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->detailResponse() + ['phase' => 'PRE_AUTH', 'paymentStatus' => 'SUCCESS']),
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => 'SIP-10045', 'price' => 149.90]),
            ]),
        ]);

        $capture = $gateway->capture(new CaptureRequest(
            referenceTransactionId: '24478123',
            amount: 0,
        ));

        $this->assertTrue($capture->success);
        $this->assertSame(TransactionStatus::Captured, $capture->status);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/detail', (string) $this->history[0]['request']->getUri());
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/postauth', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('"paidPrice":"149.90"', (string) $this->history[1]['request']->getBody());
    }

    public function testCaptureRejectsNegativeAmount(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([]),
        ]);

        $this->expectException(CaptureException::class);
        $this->expectExceptionMessage('iyzico capture amount must be greater than 0.');
        $gateway->capture(new CaptureRequest(
            referenceTransactionId: '24478123',
            amount: -1,
        ));
    }

    public function testCancelFailureThrows(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'failure', 'errorMessage' => 'Cancel rejected']),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: '24478123'));
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'failure', 'errorMessage' => 'Refund rejected']),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest(
            referenceTransactionId: '24478123',
            amount: 14990,
        ));
    }

    public function testCreatePaymentFormSendsSelectedCurrency(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: IyzicoCurrency::Usd->value,
        ));

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('USD', $body['currency'] ?? null);
    }

    public function testCreatePaymentFormMapsTlAliasToTry(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('TRY', $body['currency'] ?? null);
    }

    public function testUnsupportedCurrencyIsRejected(): void
    {
        $this->expectException(PaymentException::class);
        (new IyzicoGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'JPY',
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'api_key' => 'sandbox-api-key',
            'secret_key' => 'test-secret-key',
            'test_mode' => true,
            'buyer' => [
                'id' => 'BY789',
                'name' => 'John',
                'surname' => 'Doe',
                'identityNumber' => '74300864791',
                'email' => 'buyer@example.com',
                'gsmNumber' => '+905350000000',
                'registrationAddress' => 'Istanbul',
                'city' => 'Istanbul',
                'country' => 'Turkey',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function initializeResponse(): array
    {
        $payload = [
            'status' => 'success',
            'conversationId' => 'SIP-10045',
            'token' => 'token-1',
            'checkoutFormContent' => '<script type="text/javascript">var iyziInit = {};</script>',
            'paymentPageUrl' => 'https://sandbox-api.iyzipay.com/checkoutform/token-1',
        ];
        $payload['signature'] = (new IyzicoHash())->responseSignature(
            [$payload['conversationId'], $payload['token']],
            'test-secret-key',
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function retrieveResponse(string $paymentStatus = 'SUCCESS'): array
    {
        $payload = [
            'status' => 'success',
            'conversationId' => 'SIP-10045',
            'price' => 149.90,
            'paidPrice' => 149.90,
            'installment' => 1,
            'paymentId' => '24478123',
            'fraudStatus' => 1,
            'basketId' => 'SIP-10045',
            'currency' => 'TRY',
            'authCode' => '930115',
            'phase' => 'AUTH',
            'hostReference' => 'mock00007iyzihostrfn',
            'token' => 'token-1',
            'paymentStatus' => $paymentStatus,
        ];
        $hash = new IyzicoHash();
        $payload['signature'] = $hash->responseSignature([
            $payload['paymentStatus'],
            $payload['paymentId'],
            $payload['currency'],
            $payload['basketId'],
            $payload['conversationId'],
            '149.9',
            '149.9',
            $payload['token'],
        ], 'test-secret-key');

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function detailResponse(): array
    {
        return [
            'status' => 'success',
            'conversationId' => 'SIP-10045',
            'price' => 149.90,
            'paidPrice' => 149.90,
            'paymentId' => '24478123',
            'fraudStatus' => 1,
            'basketId' => 'SIP-10045',
            'currency' => 'TRY',
            'authCode' => '930115',
            'phase' => 'AUTH',
            'paymentStatus' => 'SUCCESS',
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
    private function endpointsOf(IyzicoGateway $gateway): array
    {
        $property = new \ReflectionProperty(IyzicoGateway::class, 'endpoints');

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
