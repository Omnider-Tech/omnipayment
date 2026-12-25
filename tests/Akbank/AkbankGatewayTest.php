<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Akbank;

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
use OmniPayment\Gateways\Akbank\AkbankCurrency;
use OmniPayment\Gateways\Akbank\AkbankGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\AkbankHash;
use PHPUnit\Framework\TestCase;

final class AkbankGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresSafeIdsAndSecret(): void
    {
        $this->expectException(GatewayException::class);
        new AkbankGateway([
            'merchant_safe_id' => str_repeat('A', 32),
            'terminal_safe_id' => str_repeat('B', 32),
        ]);
    }

    public function testConstructorRejectsShortSafeId(): void
    {
        $this->expectException(GatewayException::class);
        new AkbankGateway($this->config(['merchant_safe_id' => 'short']));
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new AkbankGateway($this->config([
            'api_base_url' => 'http://apipre.akbank.com/api/v1/payment/virtualpos',
        ]));
    }

    public function testTestModeSelectsTestEndpoints(): void
    {
        $gateway = new AkbankGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('akbank', $gateway->name());
        $this->assertSame('https://virtualpospaymentgatewaypre.akbank.com/payhosting', $endpoints['payment']);
        $this->assertSame('https://apipre.akbank.com/api/v1/payment/virtualpos', $endpoints['api']);
    }

    public function testLiveModeSelectsLiveEndpoints(): void
    {
        $gateway = new AkbankGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://virtualpospaymentgateway.akbank.com/payhosting', $endpoints['payment']);
        $this->assertSame('https://api.akbank.com/api/v1/payment/virtualpos', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesAkbank(): void
    {
        $client = PaymentClient::make('akbank', $this->config());

        $this->assertSame('akbank', $client->gateway()->name());
        $this->assertSame('akbank', PaymentClient::akbank($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormSignsHostingFieldsWithoutCardOrSecret(): void
    {
        $gateway = new AkbankGateway($this->config());
        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            customerEmail: 'ali@ornek.com',
        ));

        $this->assertSame('https://virtualpospaymentgatewaypre.akbank.com/payhosting', $form->action);
        $this->assertSame('SIP-10045', $form->orderId);
        $this->assertSame(14990, $form->amount);
        $this->assertSame('3D_PAY_HOSTING', $form->fields['paymentModel']);
        $this->assertSame('3000', $form->fields['txnCode']);
        $this->assertSame('149.90', $form->fields['amount']);
        $this->assertSame('949', $form->fields['currencyCode']);
        $this->assertSame('1', $form->fields['installCount']);
        $this->assertSame('ali@ornek.com', $form->fields['emailAddress']);
        $this->assertArrayNotHasKey('secretKey', $form->fields);
        $this->assertArrayNotHasKey('secret_key', $form->fields);
        $this->assertArrayNotHasKey('creditCard', $form->fields);
        $this->assertArrayNotHasKey('cvv', $form->fields);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{128}$/', $form->fields['randomNumber']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.000$/', $form->fields['requestDateTime']);

        $expected = (new AkbankHash())->generateFrom([
            $form->fields['paymentModel'],
            $form->fields['txnCode'],
            $form->fields['merchantSafeId'],
            $form->fields['terminalSafeId'],
            $form->fields['orderId'],
            $form->fields['lang'],
            $form->fields['amount'],
            '',
            '',
            '',
            $form->fields['currencyCode'],
            $form->fields['installCount'],
            $form->fields['okUrl'],
            $form->fields['failUrl'],
            $form->fields['emailAddress'],
            '',
            '',
            '',
            '',
            $form->fields['randomNumber'],
            $form->fields['requestDateTime'],
            '',
        ], 'test-secret');
        $this->assertSame($expected, $form->fields['hash']);
        $this->assertStringContainsString('payhosting', $form->html);
        $this->assertStringNotContainsString('test-secret', $form->html);
    }

    public function testCreatePaymentFormSendsUsdCurrencyCode(): void
    {
        $form = (new AkbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: AkbankCurrency::Usd->value,
        ));

        $this->assertSame('840', $form->fields['currencyCode']);
    }

    public function testCreatePaymentFormMapsTlAliasToTry(): void
    {
        $form = (new AkbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));

        $this->assertSame('949', $form->fields['currencyCode']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        (new AkbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testCreatePaymentFormRejectsHttpReturnUrl(): void
    {
        $this->expectException(PaymentException::class);
        (new AkbankGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'http://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $gateway = new AkbankGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ]));

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('SIP-10045', $response->orderId);
        $this->assertSame(3, $response->installment);
        $this->assertIsArray($response->raw['fields'] ?? null);
        $this->assertSame('3', $response->raw['fields']['installCount'] ?? null);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
        $this->assertArrayNotHasKey('secret_key', $response->raw['fields']);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new AkbankGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('411024360239', $response->rrn);
        $this->assertSame('306460', $response->authCode);
        $this->assertSame('SIP-10045', $response->orderId);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $payload = json_decode($body, true);
        $this->assertSame('1010', $payload['txnCode'] ?? null);
        $this->assertSame('SIP-10045', $payload['order']['orderId'] ?? null);
        $this->assertSame(
            (new AkbankHash())->generate($body, 'test-secret'),
            $request->getHeaderLine('auth-hash'),
        );
        $this->assertSame('https://apipre.akbank.com/api/v1/payment/virtualpos', (string) $request->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['hash'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new AkbankGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForSignedCancel(): void
    {
        $response = (new AkbankGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'txnCode' => '',
                'responseCode' => 'VPS-3008',
                'responseMessage' => 'VPS-3008 - Kullanıcı tarafından iptal edildi.',
                'hashParams' => 'responseCode+responseMessage+merchantSafeId+terminalSafeId+orderId+okUrl+failUrl+responseRandomNumber',
                'responseRandomNumber' => 'ABC123',
                'okUrl' => 'https://www.store.com/success',
                'failUrl' => 'https://www.store.com/fail',
            ], ['rrn', 'authCode', 'hostResponseCode', 'hostMessage']),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
        $this->assertSame('VPS-3008', $response->resultCode);
    }

    public function testVerifyPaymentFormRejectsAmountMismatch(): void
    {
        $this->expectException(VerificationException::class);
        (new AkbankGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(['amount' => '1.00']),
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenPayloadEmpty(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('411024360239', $response->transactionId);
    }

    public function testVerifyPaymentFormEmptyPayloadStaysPendingWhenHistoryEmpty(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'txnCode' => '1010',
                    'responseCode' => 'VPS-0000',
                    'responseMessage' => 'BAŞARILI',
                    'txnDetailList' => [],
                ]),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
    }

    public function testQueryReadsPaidSaleFromHistory(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($query->success);
        $this->assertFalse($query->pending);
        $this->assertSame('paid', $query->status);
        $this->assertSame(14990, $query->transactions[0]['amount'] ?? null);
        $this->assertSame(14990, $query->transactions[0]['remainingAmount'] ?? null);
    }

    public function testQueryRejectsAmountMismatch(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 100,
        ));
    }

    public function testQueryUnreadableResponseIsUncertain(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], '{"ok":true}'),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP-10045'));
    }

    public function testCancelPostsVoidAndReadsSuccess(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'txnCode' => '1003',
                    'responseCode' => 'VPS-0000',
                    'responseMessage' => 'BAŞARILI',
                    'hostResponseCode' => '00',
                    'hostMessage' => '000 ONAY',
                    'order' => ['orderId' => 'SIP-10045'],
                    'transaction' => [
                        'authCode' => '306460',
                        'rrn' => '411024360239',
                        'batchNumber' => 43,
                        'stan' => 90,
                    ],
                ]),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertSame('411024360239', $response->rrn);

        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('1003', $payload['txnCode'] ?? null);
        $this->assertArrayNotHasKey('transaction', $payload);
    }

    public function testCancelFailureThrows(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'txnCode' => '1003',
                    'responseCode' => 'VPS-1005',
                    'responseMessage' => 'VPS-1005 - Islem bulunamadi',
                ]),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
    }

    public function testRefundWithoutAmountUsesRemainingHistory(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
                $this->json([
                    'txnCode' => '1002',
                    'responseCode' => 'VPS-0000',
                    'responseMessage' => 'BAŞARILI',
                    'hostResponseCode' => '00',
                    'order' => ['orderId' => 'SIP-10045'],
                    'transaction' => ['rrn' => '411024360240', 'authCode' => '306461'],
                ]),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);

        $refund = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('1002', $refund['txnCode'] ?? null);
        $this->assertSame('149.90', $refund['transaction']['amount'] ?? null);
        $this->assertSame(949, $refund['transaction']['currencyCode'] ?? null);
    }

    public function testRefundSendsUsdCurrencyCode(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
                $this->json([
                    'txnCode' => '1002',
                    'responseCode' => 'VPS-0000',
                    'hostResponseCode' => '00',
                    'order' => ['orderId' => 'SIP-10045'],
                    'transaction' => ['rrn' => '411024360240'],
                ]),
            ]),
        ]);

        $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
            currency: 'USD',
        ));

        $refund = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame(840, $refund['transaction']['currencyCode'] ?? null);
    }

    public function testPartialRefundSendsRequestedAmount(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
                $this->json([
                    'txnCode' => '1002',
                    'responseCode' => 'VPS-0000',
                    'hostResponseCode' => '00',
                    'order' => ['orderId' => 'SIP-10045'],
                    'transaction' => ['rrn' => '411024360241'],
                ]),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 5000,
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);

        $refund = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('50.00', $refund['transaction']['amount'] ?? null);
    }

    public function testPartialRefundRejectsFullRemainingAmount(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
            orderId: 'SIP-10045',
        ));
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new AkbankGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->historyBody()),
                $this->json([
                    'txnCode' => '1002',
                    'responseCode' => 'VPS-1005',
                    'responseMessage' => 'VPS-1005 - Islem bulunamadi',
                ]),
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
            'merchant_safe_id' => str_repeat('A', 32),
            'terminal_safe_id' => str_repeat('B', 32),
            'secret_key' => 'test-secret',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @param list<string> $remove
     * @return array<string, string>
     */
    private function signedCallback(array $overrides = [], array $remove = []): array
    {
        $payload = $overrides + [
            'txnCode' => '3000',
            'responseCode' => 'VPS-0000',
            'responseMessage' => 'BAŞARILI',
            'hostResponseCode' => '00',
            'hostMessage' => '000 ONAY',
            'merchantSafeId' => str_repeat('A', 32),
            'terminalSafeId' => str_repeat('B', 32),
            'orderId' => 'SIP-10045',
            'amount' => '149.90',
            'installCount' => '1',
            'authCode' => '306460',
            'rrn' => '411024360239',
            'hashParams' => 'responseCode+responseMessage+merchantSafeId+terminalSafeId+orderId+amount+authCode+rrn',
        ];

        foreach ($remove as $key) {
            unset($payload[$key]);
        }

        $values = '';
        foreach (explode('+', (string) $payload['hashParams']) as $param) {
            $values .= (string) ($payload[$param] ?? '');
        }
        $payload['hash'] = (new AkbankHash())->generate($values, 'test-secret');

        /** @var array<string, string> $payload */
        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function historyBody(): array
    {
        return [
            'txnCode' => '1010',
            'responseCode' => 'VPS-0000',
            'responseMessage' => 'BAŞARILI',
            'hostResponseCode' => '00',
            'order' => ['orderId' => 'SIP-10045'],
            'txnDetailList' => [[
                'txnCode' => '3000',
                'responseCode' => 'VPS-0000',
                'orderId' => 'SIP-10045',
                'amount' => '149.90',
                'authCode' => '306460',
                'rrn' => '411024360239',
                'installCount' => 1,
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
    private function endpointsOf(AkbankGateway $gateway): array
    {
        $property = new \ReflectionProperty(AkbankGateway::class, 'endpoints');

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
