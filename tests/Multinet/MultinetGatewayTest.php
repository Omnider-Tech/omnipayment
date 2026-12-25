<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Multinet;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\MultinetHash;
use PHPUnit\Framework\TestCase;

final class MultinetGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantTerminalAndSalt(): void
    {
        $this->expectException(GatewayException::class);
        new MultinetGateway([
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'token' => 'user-token',
        ]);
    }

    public function testConstructorRequiresLoginWhenTokenMissing(): void
    {
        $this->expectException(GatewayException::class);
        new MultinetGateway([
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'salt_key' => 'salt-key',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new MultinetGateway($this->config() + [
            'api_base_url' => 'http://test-posvent-rest.inventiv.services',
        ]);
    }

    public function testTestModeSelectsTestEndpoints(): void
    {
        $gateway = new MultinetGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('multinet', $gateway->name());
        $this->assertSame(
            'https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment',
            $endpoints['payment'],
        );
        $this->assertSame(
            'https://test-posvent-rest.inventiv.services/OnlinePaymentService/GetValidTransactionInfo',
            $endpoints['query'],
        );
    }

    public function testLiveModeSelectsLiveEndpoints(): void
    {
        $gateway = new MultinetGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame(
            'https://multiwebpos.multinet.com.tr/ThreeDPayment/ThreeDPayment',
            $endpoints['payment'],
        );
        $this->assertSame(
            'https://webservices.multinet.com.tr/acquiring.rest/OnlinePaymentService/RollbackWithSign',
            $endpoints['rollback'],
        );
    }

    public function testPaymentClientFactoryUsesMultinet(): void
    {
        $client = PaymentClient::make('multinet', $this->config());

        $this->assertSame('multinet', $client->gateway()->name());
        $this->assertSame('multinet', PaymentClient::multinet($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormPadsMerchantIdAndSignsOnServer(): void
    {
        $gateway = new MultinetGateway($this->config());
        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('order-1001'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/error',
        ));

        $this->assertSame('https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment', $form->action);
        $this->assertSame('order-1001', $form->orderId);
        $this->assertSame('000123', $form->fields['merchantId']);
        $this->assertSame('1000TRY', $form->fields['transactionDetails[0][Amount]']);
        $this->assertSame('142', $form->fields['transactionDetails[0][MerchantProductId]']);
        $this->assertSame('user-token', $form->fields['authorizationToken']);
        $this->assertArrayNotHasKey('saltKey', $form->fields);
        $this->assertArrayNotHasKey('salt_key', $form->fields);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $form->fields['requestId']);

        $expected = (new MultinetHash())->generateFrom([
            'salt-key',
            '000123',
            '555555',
            'order-1001',
            '1000TRY',
            '142',
            $form->fields['requestId'],
        ]);
        $this->assertSame($expected, $form->fields['sign']);
        $this->assertStringContainsString('transactionDetails[0][Amount]', $form->html);
        $this->assertStringNotContainsString('salt-key', $form->html);
    }

    public function testCreatePaymentFormLogsInWhenTokenMissing(): void
    {
        $gateway = new MultinetGateway($this->loginConfig(), [
            'guzzle' => $this->guzzle([
                $this->json($this->loginBody()),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('order-1001'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/error',
        ));

        $this->assertSame('login-user-token', $form->fields['authorizationToken']);
        $login = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('app-key', $login['appToken']);
        $this->assertSame('tr-TR', $login['languageCode']);
        $this->assertArrayHasKey('requestId', $login);
        $this->assertSame(
            'https://test-posvent-rest.inventiv.services/RegisterService/Login',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testPayReturnsPendingForm(): void
    {
        $gateway = new MultinetGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/error',
        ]));

        $response = $gateway->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('order-1001'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertIsArray($response->raw['fields'] ?? null);
        $this->assertSame('1000TRY', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresCallbackUrls(): void
    {
        $gateway = new MultinetGateway($this->config());

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('order-1001'),
        ));
    }

    public function testVerifyPaymentFormAcceptsSignedCallbackAndConfirmsQuery(): void
    {
        $requestId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $sign = (new MultinetHash())->generateFrom(['salt-key', '59524257', $requestId]);
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'False',
                'resultCode' => '0',
                'resultMessage' => 'OK',
                'transferServerRefNo' => '59524257',
                'responseSign' => rawurlencode($sign),
                'requestId' => $requestId,
                'storedRequestId' => $requestId,
                'isFiscal' => 'False',
            ],
            orderId: 'order-1001',
            amount: 1000,
            requestId: $requestId,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('59524257', $response->transactionId);
        $this->assertSame('order-1001', $response->orderId);

        $query = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('user-token', $query['appToken']);
        $this->assertSame(1, $query['transferReference']['type']);
        $this->assertSame('order-1001', $query['transferReference']['refNo']);
        $this->assertSame('000123', $query['merchantId']);
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenPayloadEmpty(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'order-1001',
            amount: 1000,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('59524257', $response->transactionId);
    }

    public function testVerifyPaymentFormRejectsFailedQueryAfterSignedCallback(): void
    {
        $requestId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $sign = (new MultinetHash())->generateFrom(['salt-key', '59524257', $requestId]);
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 65565,
                    'ResultMessage' => 'İşlem başarısız',
                    'Result' => [],
                ]),
            ]),
        ]);

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'False',
                'resultCode' => '0',
                'transferServerRefNo' => '59524257',
                'responseSign' => $sign,
                'requestId' => $requestId,
            ],
            orderId: 'order-1001',
            amount: 1000,
            requestId: $requestId,
        ));
    }

    public function testVerifyPaymentFormRequiresStoredRequestId(): void
    {
        $requestId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $sign = (new MultinetHash())->generateFrom(['salt-key', '59524257', $requestId]);
        $gateway = new MultinetGateway($this->config());

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'False',
                'resultCode' => '0',
                'transferServerRefNo' => '59524257',
                'responseSign' => $sign,
                'requestId' => $requestId,
            ],
            orderId: 'order-1001',
            amount: 1000,
        ));
    }

    public function testVerifyPaymentFormRejectsMismatchedRequestId(): void
    {
        $requestId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $sign = (new MultinetHash())->generateFrom(['salt-key', '59524257', $requestId]);
        $gateway = new MultinetGateway($this->config());

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'False',
                'resultCode' => '0',
                'transferServerRefNo' => '59524257',
                'responseSign' => $sign,
                'requestId' => $requestId,
            ],
            orderId: 'order-1001',
            amount: 1000,
            requestId: 'bbbbbbbb-cccc-4ddd-8eee-ffffffffffff',
        ));
    }

    public function testVerifyPaymentFormKeepsPendingWhenQueryHasNoRecord(): void
    {
        $requestId = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $sign = (new MultinetHash())->generateFrom(['salt-key', '59524257', $requestId]);
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 65510,
                    'ResultMessage' => 'Kayıt yok',
                    'Result' => [],
                ]),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'False',
                'resultCode' => '0',
                'transferServerRefNo' => '59524257',
                'responseSign' => $sign,
                'requestId' => $requestId,
            ],
            orderId: 'order-1001',
            amount: 1000,
            requestId: $requestId,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('59524257', $response->transactionId);
    }

    public function testVerifyPaymentFormRejectsInvalidSignAndUserCancel(): void
    {
        $gateway = new MultinetGateway($this->config());

        try {
            $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
                payload: [
                    'hasError' => 'False',
                    'resultCode' => '0',
                    'transferServerRefNo' => '59524257',
                    'responseSign' => 'invalid',
                    'requestId' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                ],
                orderId: 'order-1001',
                amount: 1000,
                requestId: 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            ));
            $this->fail('Invalid callback sign must fail.');
        } catch (VerificationException) {
        }

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'hasError' => 'True',
                'resultCode' => '59203',
                'resultMessage' => 'Kullanıcı iptal etti',
            ],
            orderId: 'order-1001',
            amount: 1000,
        ));
    }

    public function testQueryRequiresStateAndProcess(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['State' => 2, 'Process' => 1])),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'order-1001', amount: 1000));
    }

    public function testQueryRejectsAmountMismatch(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Amount' => '2500TRY'])),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'order-1001', amount: 1000));
    }

    public function testQueryTreatsMissingRecordAsPending(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 65510,
                    'ResultMessage' => 'Kayıt yok',
                    'Result' => [],
                ]),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(orderId: 'order-1001'));

        $this->assertFalse($response->success);
        $this->assertTrue($response->pending);
        $this->assertSame('pending', $response->status);
    }

    public function testQueryUsesServerRefWhenTransactionIdHasNoHyphen(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody()),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(transactionId: '59524257'));

        $this->assertTrue($response->success);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(2, $payload['transferReference']['type']);
        $this->assertSame('59524257', $payload['transferReference']['refNo']);
    }

    public function testRefundCancelsWhenSaleIsCancelable(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Cancelable' => true, 'IsRefundable' => false])),
                $this->signedRollback(),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: '59524257',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('2', $payload['reason']);
        $this->assertSame('0TRY', $payload['refundAmount']);
        $this->assertSame('000123', $payload['account']);
        $this->assertNotSame('order-1001', $payload['rollbackClientRefNo']);
        $this->assertSame(
            (new MultinetHash())->generateFrom([
                'salt-key',
                '000123',
                '555555',
                $payload['rollbackClientRefNo'],
                '2',
                $payload['requestId'],
            ]),
            $payload['sign'],
        );
    }

    public function testRefundUsesReasonFourWhenOnlyRefundable(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Cancelable' => false, 'IsRefundable' => true])),
                $this->signedRollback(),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: '59524257',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('4', $payload['reason']);
    }

    public function testRefundRetriesReasonFourWhenCancelFailsAndSaleIsRefundable(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Cancelable' => true, 'IsRefundable' => true])),
                $this->json([
                    'ResultCode' => 65512,
                    'ResultMessage' => 'İptal edilemedi',
                    'Result' => [],
                ]),
                $this->signedRollback(),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: '59524257',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $cancel = json_decode((string) $this->history[1]['request']->getBody(), true);
        $refund = json_decode((string) $this->history[2]['request']->getBody(), true);
        $this->assertSame('2', $cancel['reason']);
        $this->assertSame('4', $refund['reason']);
        $this->assertNotSame($cancel['rollbackClientRefNo'], $refund['rollbackClientRefNo']);
    }

    public function testPartialRefundUsesReasonNine(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Cancelable' => false, 'IsRefundable' => true])),
                $this->signedRollback('-500TRY'),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: '59524257',
            amount: 500,
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('9', $payload['reason']);
        $this->assertSame('500TRY', $payload['refundAmount']);
    }

    public function testReversalUsesReasonThreeAndClientRef(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->signedRollback(),
            ]),
        ]);

        $response = $gateway->reversal(new ReversalRequest(
            referenceTransactionId: 'order-1001',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Reversed, $response->status);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('3', $payload['reason']);
        $this->assertSame(1, $payload['referenceToRollback']['type']);
        $this->assertSame('order-1001', $payload['referenceToRollback']['refNo']);
    }

    public function testRollbackRejectsInvalidResponseSign(): void
    {
        $gateway = new MultinetGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody(['Cancelable' => true])),
                $this->json([
                    'ResultCode' => 0,
                    'ResultMessage' => 'OK',
                    'Result' => [
                        'RollbackServerRefNo' => '7001',
                        'Amount' => '-1000TRY',
                        'Sign' => 'invalid',
                    ],
                ]),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest(
            referenceTransactionId: '59524257',
            orderId: 'order-1001',
        ));
    }

    public function testReversalRejectsServerRefOnly(): void
    {
        $gateway = new MultinetGateway($this->config());

        $this->expectException(ReversalException::class);
        $gateway->reversal(new ReversalRequest(
            referenceTransactionId: '59524257',
        ));
    }

    public function testRefreshTokenIsUsedWhenUserTokenExpired(): void
    {
        $gateway = new MultinetGateway($this->loginConfig(), [
            'guzzle' => $this->guzzle([
                $this->json($this->loginBody('expired-user-token', 'refresh-token', '2020-01-01 00:00:00')),
                $this->json($this->loginBody('fresh-user-token', 'refresh-token-2', '2099-01-01 00:00:00')),
                $this->json($this->queryBody()),
            ]),
        ]);

        $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('order-1001'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/error',
        ));
        $query = $gateway->query(new QueryRequest(orderId: 'order-1001'));

        $this->assertTrue($query->success);
        $this->assertSame(
            'https://test-posvent-rest.inventiv.services/RegisterService/RefreshToken',
            (string) $this->history[1]['request']->getUri(),
        );
        $refresh = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('refresh-token', $refresh['refreshToken']);
        $queryPayload = json_decode((string) $this->history[2]['request']->getBody(), true);
        $this->assertSame('fresh-user-token', $queryPayload['appToken']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'salt_key' => 'salt-key',
            'token' => 'user-token',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loginConfig(): array
    {
        return [
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'salt_key' => 'salt-key',
            'app_token' => 'app-key',
            'email' => 'merchant@example.com',
            'password' => 'secret',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loginBody(
        string $userToken = 'login-user-token',
        string $refreshToken = 'refresh-token',
        string $expires = '2099-01-01 00:00:00',
    ): array {
        return [
            'ResultCode' => 0,
            'ResultMessage' => 'OK',
            'Result' => [
                'UserToken' => $userToken,
                'RefreshToken' => $refreshToken,
                'ExpirationDate' => $expires,
                'RefreshTokenExpirationDate' => '2099-01-01 00:00:00',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function queryBody(array $overrides = []): array
    {
        return [
            'ResultCode' => 0,
            'ResultMessage' => 'OK',
            'Result' => $overrides + [
                'ServerRefNo' => '59524257',
                'ClientRequestRefNo' => 'order-1001',
                'Amount' => '1000TRY',
                'State' => 1,
                'Process' => 1,
                'Cancelable' => true,
                'IsRefundable' => true,
            ],
        ];
    }

    /**
     * @return callable(\Psr\Http\Message\RequestInterface): Response
     */
    private function signedRollback(string $amount = '-1000TRY'): callable
    {
        return function ($request) use ($amount): Response {
            $payload = json_decode((string) $request->getBody(), true);
            $requestId = is_array($payload) ? (string) ($payload['requestId'] ?? '') : '';
            $sign = (new MultinetHash())->generateFrom(['salt-key', '7001', $requestId]);

            return $this->json([
                'ResultCode' => 0,
                'ResultMessage' => 'OK',
                'Result' => [
                    'RollbackServerRefNo' => '7001',
                    'Amount' => $amount,
                    'Sign' => $sign,
                ],
            ]);
        };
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
    private function endpointsOf(MultinetGateway $gateway): array
    {
        $property = new \ReflectionProperty(MultinetGateway::class, 'endpoints');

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
