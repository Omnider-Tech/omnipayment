<?php

declare(strict_types=1);

namespace OmniPayment\Tests\TokenFlex;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\TokenFlex\TokenFlexGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\TestCase;

final class TokenFlexGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new TokenFlexGateway([
            'merchant_no' => 10001,
            'terminal_no' => 20002,
            'username' => 'oas-user',
            'password' => 'oas-pass',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new TokenFlexGateway($this->config() + [
            'oas_base_url' => 'http://test-onlineauthapi.tokenflex.com.tr',
        ]);
    }

    public function testTestModeSelectsTestEndpoints(): void
    {
        $gateway = new TokenFlexGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('tokenflex', $gateway->name());
        $this->assertSame('https://test-onlineauthapi.tokenflex.com.tr', $endpoints['oas']);
        $this->assertSame('https://test-online-integration-service.tokenflex.com.tr/api/v1', $endpoints['ois']);
    }

    public function testLiveModeRequiresEndpointOverride(): void
    {
        $this->expectException(GatewayException::class);
        new TokenFlexGateway($this->config(['test_mode' => false]));
    }

    public function testLiveModeAcceptsHttpsOverride(): void
    {
        $gateway = new TokenFlexGateway($this->config([
            'test_mode' => false,
            'oas_base_url' => 'https://oas.example.test',
            'ois_base_url' => 'https://ois.example.test/api/v1',
        ]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://oas.example.test', $endpoints['oas']);
        $this->assertSame('https://ois.example.test/api/v1', $endpoints['ois']);
    }

    public function testPaymentClientFactoryUsesTokenFlex(): void
    {
        $client = PaymentClient::make('tokenflex', $this->config());

        $this->assertSame('tokenflex', $client->gateway()->name());
        $this->assertSame('tokenflex', PaymentClient::tokenflex($this->config())->gateway()->name());
    }

    public function testPaySendsSalesWithPaymentCodeAndKeepsPending(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->salesBody()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('20260820001'),
            paymentCode: '12345',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('20260820001', $response->orderId);
        $this->assertTrue($response->raw['otpRequired']);
        $this->assertArrayNotHasKey('SalesMediaData', $response->raw);
        $this->assertArrayNotHasKey('SalesMediaData', $response->raw['Data'] ?? []);

        $request = $this->history[0]['request'];
        $this->assertSame('https://test-onlineauthapi.tokenflex.com.tr/api/Transaction/Sales', (string) $request->getUri());
        $this->assertSame('oas-user', $request->getHeaderLine('Username'));
        $this->assertSame('oas-pass', $request->getHeaderLine('Password'));

        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(20260820001, $payload['ReferenceId']);
        $this->assertSame(10001, $payload['MerchantNo']);
        $this->assertSame(20002, $payload['TerminalNo']);
        $this->assertSame(7000, $payload['ServiceId']);
        $this->assertSame(1025, $payload['TransactionAmount']);
        $this->assertSame(3, $payload['SalesMediaType']);
        $this->assertSame('12345', $payload['SalesMediaData']);
    }

    public function testPayInfersQrMediaType(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->salesBody(['OtpRequired' => false])),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
            paymentCode: 'QR-DATA-VALUE',
        ));

        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(2, $payload['SalesMediaType']);
        $this->assertFalse($response->raw['otpRequired']);
        $this->assertSame(TransactionStatus::Pending, $response->status);
    }

    public function testPayRejectsMissingPaymentCode(): void
    {
        $this->expectException(PaymentException::class);
        (new TokenFlexGateway($this->config()))->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
        ));
    }

    public function testPayRejectsNonNumericReference(): void
    {
        $this->expectException(PaymentException::class);
        (new TokenFlexGateway($this->config()))->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('order-1001'),
            paymentCode: '12345',
        ));
    }

    public function testPayFailsWhenSalesIsSuccessFalse(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Status' => 1,
                    'Data' => [
                        'IsSuccess' => false,
                        'ErrorCode' => 141,
                        'Description' => 'Yetersiz bakiye',
                    ],
                ]),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
            paymentCode: '12345',
        ));
    }

    public function testPayTimeoutRecoversFromSaleStatus(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new ConnectException('timeout', new Request('POST', 'https://test-onlineauthapi.tokenflex.com.tr/api/Transaction/Sales')),
                $this->json($this->statusBody(7, 1025)),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
            paymentCode: '12345',
        ));

        $this->assertTrue($response->success);
        $this->assertTrue($response->raw['otpRequired']);
        $this->assertSame(TransactionStatus::Pending, $response->status);
    }

    public function testQueryMapsSucceededStatus(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(orderId: '1001'));

        $this->assertTrue($response->success);
        $this->assertFalse($response->pending);
        $this->assertSame('paid', $response->status);
        $this->assertSame(3, $response->transactions[0]['status']);
    }

    public function testQueryMapsWaitingOtpAsPending(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(7, 1025)),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(transactionId: '1001'));

        $this->assertFalse($response->success);
        $this->assertTrue($response->pending);
        $this->assertSame('pending', $response->status);
    }

    public function testQueryThrowsWhenTransactionMissing(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Status' => 0,
                    'Code' => 191,
                    'Message' => 'İşlem bulunamadı',
                    'Data' => null,
                ]),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: '1001'));
    }

    public function testVerifyOtpAndResendOtp(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Status' => 1, 'Data' => null]),
                $this->json(['Status' => 1, 'Data' => null]),
            ]),
        ]);

        $verified = $gateway->verifyOtp(new VerifyOtpRequest('1001', 1025, '654321'));
        $resent = $gateway->resendOtp(new ResendOtpRequest('1001'));

        $this->assertTrue($verified->success);
        $this->assertTrue($resent->success);
        $this->assertStringContainsString('/VerifyOtp', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/ReSendOtp', (string) $this->history[1]['request']->getUri());

        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('654321', $payload['OtpCode']);
        $this->assertSame(1025, $payload['TransactionAmount']);
    }

    public function testCaptureConfirmsProvision(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(2, 1025)),
                $this->json(['Status' => 1, 'Data' => null]),
            ]),
        ]);

        $response = $gateway->capture(new CaptureRequest('1001', 950));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertStringContainsString('/GetSaleStatus', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/Confirm', (string) $this->history[1]['request']->getUri());
        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame(950, $payload['TransactionAmount']);
    }

    public function testCancelRollsBackAfterStatusQuery(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(7, 1025)),
                $this->json(['Status' => 1, 'Data' => null]),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest('1001'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('/GetSaleStatus', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/Rollback', (string) $this->history[1]['request']->getUri());

        $payload = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame(1025, $payload['TransactionAmount']);
    }

    public function testCancelRejectsConfirmedSale(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest('1001'));
    }

    public function testRefundVoidsConfirmedSale(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
                $this->json(['Status' => 1, 'Data' => null]),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest('1001'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('/Void', (string) $this->history[1]['request']->getUri());
    }

    public function testRefundFallsBackToOisAfterEndOfDay(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 12995)),
                $this->json(['Status' => 0, 'Code' => 202, 'Message' => 'İptal gerçekleştirilemiyor', 'Data' => null]),
                $this->json($this->statusBody(3, 12995)),
                $this->json($this->loginBody()),
                $this->json(['type' => null, 'title' => null, 'status' => 200, 'detail' => null, 'errors' => null]),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest('1001'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('/GetSaleStatus', (string) $this->history[2]['request']->getUri());
        $this->assertStringContainsString('/Auth/Login', (string) $this->history[3]['request']->getUri());
        $this->assertStringContainsString('/CreatePaymentCorrectionIntegration', (string) $this->history[4]['request']->getUri());
        $this->assertSame('Bearer ois-token', $this->history[4]['request']->getHeaderLine('Authorization'));

        $payload = json_decode((string) $this->history[4]['request']->getBody(), true);
        $this->assertSame(20002, $payload['terminalNo']);
        $this->assertSame(1001, $payload['referenceNo']);
        $this->assertEquals(129.95, $payload['amount']);
    }

    public function testPartialRefundUsesOisOnly(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
                $this->json($this->loginBody()),
                $this->json(['type' => null, 'title' => null, 'status' => 200, 'detail' => null, 'errors' => null]),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest('1001', 500));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $payload = json_decode((string) $this->history[2]['request']->getBody(), true);
        $this->assertEquals(5.0, $payload['amount']);
    }

    public function testPayTimeoutRejectedStatusFailsSale(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new ConnectException('timeout', new Request('POST', 'https://test-onlineauthapi.tokenflex.com.tr/api/Transaction/Sales')),
                $this->json($this->statusBody(5, 1025)),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
            paymentCode: '12345',
        ));
    }

    public function testRefundTimeoutRecoversWhenAlreadyVoided(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
                new ConnectException('timeout', new Request('POST', 'https://test-onlineauthapi.tokenflex.com.tr/api/Transaction/Void')),
                $this->json($this->statusBody(6, 1025)),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest('1001'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
    }

    public function testOisRetriesLoginAfterUnauthorized(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
                $this->json($this->loginBody()),
                new Response(401, ['Content-Type' => 'application/json'], json_encode(['status' => 401], JSON_THROW_ON_ERROR)),
                $this->json($this->loginBody()),
                $this->json(['type' => null, 'title' => null, 'status' => 200, 'detail' => null, 'errors' => null]),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest('1001', 500));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('/Auth/Login', (string) $this->history[3]['request']->getUri());
    }

    public function testDuplicatePaymentCorrectionIsTreatedAsSuccess(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(3, 1025)),
                $this->json($this->loginBody()),
                new Response(400, ['Content-Type' => 'application/json'], json_encode([
                    'type' => 'Business',
                    'title' => 'Rule Violation',
                    'status' => 400,
                    'detail' => 'Sistemde Terminal ve Referans Numarası ile kayıtlı harcama itirazı bulunmaktadır.',
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest('1001', 500));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
    }

    public function testSettlementAndReportingEndpoints(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Status' => 1, 'Data' => [10, 11]]),
                $this->json(['Status' => 1, 'Data' => null]),
                $this->json(['Status' => 1, 'Data' => [['TransactionCount' => 2, 'BatchTotal' => 2000.0]]]),
                $this->json(['Status' => 1, 'Data' => [['TransactionAmount' => 1000.0, 'Status' => 3, 'Voided' => false, 'CardNo' => 1]]]),
                $this->json(['Status' => 1, 'Data' => [
                    ['TransactionAmount' => 1000.0, 'Status' => 3, 'Voided' => false],
                    ['TransactionAmount' => 500.0, 'Status' => 5, 'Voided' => false],
                ]]),
                $this->json(['Status' => 1, 'Data' => [
                    ['TransactionAmount' => 1000.0, 'ReferenceId' => 1001],
                ]]),
                $this->json(['Status' => 1, 'Data' => []]),
                new Response(200, ['Content-Type' => 'text/plain'], 'oas-ok'),
                new Response(200, ['Content-Type' => 'text/plain'], 'ois-ok'),
            ]),
        ]);

        $open = $gateway->openBatch(new OpenBatchRequest());
        $this->assertSame('10', $open->batchNo);
        $this->assertSame(2, $open->totalCount);

        $eod = $gateway->eod(10);
        $this->assertSame(1, $eod['Status']);

        $summary = $gateway->batchSummary(10);
        $this->assertSame(2, $summary['Data'][0]['TransactionCount']);

        $batch = $gateway->batchTransactions(10);
        $this->assertArrayNotHasKey('CardNo', $batch['Data'][0]);

        $settlement = $gateway->settlement(new SettlementRequest('2026-08-01', '2026-08-20'));
        $this->assertSame(2, $settlement->totalCount);
        $this->assertSame(1000, $settlement->totals[0]->amount);

        $detail = $gateway->settlementDetail(new SettlementDetailRequest('2026-08-20', '2026-08-20'));
        $this->assertSame(1, $detail->totalItemCount);
        $this->assertSame(1001, $detail->transactions[0]['ReferenceId']);
        $this->assertStringContainsString('/GetAllTransactionsByDateRange', (string) $this->history[4]['request']->getUri());
        $this->assertStringContainsString('/GetTransactionsByDate', (string) $this->history[5]['request']->getUri());

        $nonApp = $gateway->nonApplicationTransactions('2026-08-20', '2026-08-21', 10001);
        $this->assertSame([], $nonApp['Data']);

        $health = $gateway->healthCheck();
        $this->assertSame('oas-ok', $health['oas']);
        $this->assertSame('ois-ok', $health['ois']);
        $this->assertStringContainsString('/api/home/info', (string) $this->history[7]['request']->getUri());
        $this->assertStringContainsString('/hc', (string) $this->history[8]['request']->getUri());
    }

    public function testPaySendsStoredCardAndBalanceTransferOnSalesWithConfirm(): void
    {
        $gateway = new TokenFlexGateway($this->config(['sales_with_confirm' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->salesBody(['OtpRequired' => false])),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1025,
            order: new Order('1001'),
            paymentCode: '12345',
            useStoredCard: true,
            balanceTransferId: 'bt-1',
        ));

        $this->assertSame(TransactionStatus::Paid, $response->status);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertTrue($payload['UseStoredCard']);
        $this->assertSame('bt-1', $payload['BalanceTransferId']);
        $this->assertStringContainsString('/SalesWithConfirm', (string) $this->history[0]['request']->getUri());
    }

    public function testRefundBeforeConfirmAsksForCancel(): void
    {
        $gateway = new TokenFlexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->statusBody(2, 1025)),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest('1001'));
    }

    public function testPaymentClientOtpMethods(): void
    {
        $client = PaymentClient::tokenflex($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Status' => 1, 'Data' => null]),
            ]),
        ]);

        $response = $client->verifyOtp(new VerifyOtpRequest('1001', 1025, '111111'));
        $this->assertTrue($response->success);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_no' => 10001,
            'terminal_no' => 20002,
            'username' => 'oas-user',
            'password' => 'oas-pass',
            'ois_username' => 'ois-user',
            'ois_password' => 'ois-pass',
            'test_mode' => true,
            'status_poll_delay_ms' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $dataOverrides
     * @return array<string, mixed>
     */
    private function salesBody(array $dataOverrides = []): array
    {
        return [
            'Status' => 1,
            'Code' => null,
            'Message' => null,
            'Data' => $dataOverrides + [
                'IsSuccess' => true,
                'OtpRequired' => true,
                'TransactionId' => 'tf-1001',
                'TransactionApprovalCode' => null,
                'SalesMediaData' => '12345',
                'CardNo' => 'masked',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusBody(int $status, int $amount): array
    {
        return [
            'Status' => 1,
            'Data' => [
                'ReferenceId' => 1001,
                'MerchantNo' => 10001,
                'TerminalNo' => 20002,
                'Status' => $status,
                'TransactionAmount' => $amount,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loginBody(): array
    {
        return [
            'isSuccess' => true,
            'statusCode' => 200,
            'message' => null,
            'data' => [
                'isSuccess' => true,
                'token' => 'ois-token',
                'expiresIn' => 3600,
            ],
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
    private function endpointsOf(TokenFlexGateway $gateway): array
    {
        $property = new \ReflectionProperty(TokenFlexGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }

    /**
     * @param list<Response|ConnectException> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack, 'http_errors' => false]);
    }
}
