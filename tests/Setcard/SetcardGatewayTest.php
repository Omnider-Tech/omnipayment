<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Setcard;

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
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\SetcardHash;
use OmniPayment\Support\Http\HttpClient;
use PHPUnit\Framework\TestCase;

final class SetcardGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantTerminalAndStoreKey(): void
    {
        $this->expectException(GatewayException::class);
        new SetcardGateway([
            'merchant_id' => '111111',
            'terminal_id' => '55555555',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new SetcardGateway($this->config() + [
            'api_base_url' => 'http://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/',
        ]);
    }

    public function testTestModeSelectsTestEndpoints(): void
    {
        $gateway = new SetcardGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('setcard', $gateway->name());
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/CreateQRCode',
            $endpoints['create_qr'],
        );
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
            $endpoints['order_query'],
        );
    }

    public function testLiveModeSelectsLiveEndpoints(): void
    {
        $gateway = new SetcardGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame(
            'https://api.setcard.com.tr/VirtualPaymentServices/Payment/CreateQRCode',
            $endpoints['create_qr'],
        );
        $this->assertSame(
            'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/CancelTransaction',
            $endpoints['cancel'],
        );
    }

    public function testPaymentClientFactoryUsesSetcard(): void
    {
        $client = PaymentClient::make('setcard', $this->config());

        $this->assertSame('setcard', $client->gateway()->name());
        $this->assertSame('setcard', PaymentClient::setcard($this->config())->gateway()->name());
    }

    public function testJsonPostSendsApplicationJson(): void
    {
        $http = new HttpClient([
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], '{"errorCode":"0","responseData":{}}'),
            ]),
        ]);

        $decoded = $http->postJson(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
            ['merchantid' => '111111'],
        );

        $this->assertSame('0', $decoded['errorCode']);
        $request = $this->history[0]['request'];
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('{"merchantid":"111111"}', (string) $request->getBody());
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
            (string) $request->getUri(),
        );
    }

    public function testPayCreatesQrAndReturnsPending(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'isSuccessfull' => true,
                    'errorMessage' => '',
                    'errorCode' => null,
                    'responseData' => [
                        'QRCode' => '60000150726115090540373445710000438759',
                        'ReferenceNumber' => '72611509054037344571',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 4387,
            currency: 'TRY',
            order: new Order('order-1001'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertSame('72611509054037344571', $response->transactionId);
        $this->assertSame('60000150726115090540373445710000438759', $response->qrCode);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/CreateQRCode',
            (string) $request->getUri(),
        );
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('111111', $payload['Merchantid']);
        $this->assertSame('55555555', $payload['Terminalid']);
        $this->assertSame('order-1001', $payload['Orderid']);
        $this->assertSame('43.87', $payload['Amount']);
        $this->assertSame(2, $payload['Channel']);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['111111', '55555555', 'order-1001', '43.87', 'store-key']),
            $payload['Hash'],
        );
        $this->assertArrayNotHasKey('Pan', $payload);
    }

    public function testPayRequiresOrderIdAndTry(): void
    {
        $gateway = new SetcardGateway($this->config());

        try {
            $gateway->pay(new PaymentRequest(amount: 4387, currency: 'TRY'));
            $this->fail('Missing order.id must fail.');
        } catch (PaymentException) {
        }

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 4387,
            currency: 'USD',
            order: new Order('order-1001'),
        ));
    }

    public function testPayFailsWhenQrIsMissing(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'isSuccessfull' => false,
                    'errorCode' => 'PAY00011',
                    'errorMessage' => 'Terminalin QR satış yetkisi yok',
                    'responseData' => [],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 4387,
            order: new Order('order-1001'),
        ));
    }

    public function testQueryReturnsPaidWhenApproved(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'orderstatus' => 'Approved',
                        'transactionid' => '56947389257843907574',
                        'errorcode' => '',
                        'errormessage' => '',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(
            orderId: 'order-1001',
            amount: 4387,
        ));

        $this->assertTrue($response->success);
        $this->assertFalse($response->pending);
        $this->assertSame('paid', $response->status);
        $this->assertSame('56947389257843907574', $response->transactions[0]['transactionid']);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
            (string) $request->getUri(),
        );
        $this->assertSame('111111', $payload['merchantid']);
        $this->assertSame('55555555', $payload['terminalid']);
        $this->assertSame('order-1001', $payload['orderid']);
        $this->assertSame('43.87', $payload['amount']);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['111111', '55555555', 'order-1001', '43.87', 'store-key']),
            $payload['hash'],
        );
    }

    public function testQueryTreatsPay00001AsPending(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 'PAY00001',
                    'errorMessage' => 'Ödeme kaydı bulunamadı',
                    'responseData' => [],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(
            orderId: 'order-1001',
            amount: 4387,
        ));

        $this->assertFalse($response->success);
        $this->assertTrue($response->pending);
        $this->assertSame('pending', $response->status);
        $this->assertSame('PAY00001', $response->resultCode);
    }

    public function testQueryThrowsOnHardFailureAndRequiresAmount(): void
    {
        $missingAmount = new SetcardGateway($this->config());
        try {
            $missingAmount->query(new QueryRequest(orderId: 'order-1001'));
            $this->fail('OrderQuery amount is required.');
        } catch (QueryException) {
        }

        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'orderstatus' => 'Error',
                        'transactionid' => '',
                        'errorcode' => 'PAY00009',
                        'errormessage' => 'Yetersiz bakiye',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'order-1001',
            amount: 4387,
        ));
    }

    public function testPaymentClientQueryUsesSetcard(): void
    {
        $client = PaymentClient::setcard($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'orderstatus' => 'Approved',
                        'transactionid' => '56947389257843907574',
                        'errorcode' => '',
                        'errormessage' => '',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $client->query(new QueryRequest(
            orderId: 'order-1001',
            amount: 4387,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
    }

    public function testRefundCancelsFullTransaction(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'ReferenceNumber' => '72134386851555600656',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: '56947389257843907574',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertSame('72134386851555600656', $response->transactionId);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertSame('0', $response->resultCode);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/CancelTransaction',
            (string) $request->getUri(),
        );
        $this->assertSame('56947389257843907574', $payload['ReferenceNumber']);
        $this->assertSame('order-1001', $payload['OrderId']);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['56947389257843907574', 'order-1001', 'store-key']),
            $payload['Hash'],
        );
        $this->assertArrayNotHasKey('Amount', $payload);
    }

    public function testPartialRefundSendsRefundAmount(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 0,
                    'errorMessage' => '',
                    'responseData' => [
                        'ReferenceNumber' => '72134386851555600656',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: '56947389257843907574',
            amount: 550,
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertSame('72134386851555600656', $response->transactionId);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/PartialCancelTransaction',
            (string) $request->getUri(),
        );
        $this->assertSame('56947389257843907574', $payload['ReferenceNumber']);
        $this->assertSame('order-1001', $payload['OrderId']);
        $this->assertSame('5.50', $payload['Amount']);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['56947389257843907574', 'order-1001', '5.50', 'store-key']),
            $payload['Hash'],
        );
    }

    public function testRefundRequiresOrderIdAndThrowsOnFailure(): void
    {
        $missingOrder = new SetcardGateway($this->config());
        try {
            $missingOrder->refund(new RefundRequest(
                referenceTransactionId: '56947389257843907574',
            ));
            $this->fail('Refund orderId is required.');
        } catch (RefundException) {
        }

        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 'PAY00031',
                    'errorMessage' => 'Gün sonu alınmış işlem iptal edilemez',
                    'responseData' => [],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: '56947389257843907574',
            amount: 550,
            orderId: 'order-1001',
        ));
    }

    public function testPaymentClientRefundUsesSetcard(): void
    {
        $client = PaymentClient::setcard($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'ReferenceNumber' => '72134386851555600656',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $client->refund(new RefundRequest(
            referenceTransactionId: '56947389257843907574',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('refunded', $response->status->value);
    }

    public function testReversalCancelsApprovedSale(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'ReferenceNumber' => '72134386851555600656',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->reversal(new ReversalRequest(
            referenceTransactionId: '56947389257843907574',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Reversed, $response->status);
        $this->assertSame('72134386851555600656', $response->transactionId);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertSame('0', $response->resultCode);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/ReversalTransaction',
            (string) $request->getUri(),
        );
        $this->assertSame('56947389257843907574', $payload['ReferenceNumber']);
        $this->assertSame('order-1001', $payload['OrderId']);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['56947389257843907574', 'order-1001', 'store-key']),
            $payload['Hash'],
        );
        $this->assertArrayNotHasKey('Amount', $payload);
    }

    public function testReversalRequiresOrderIdAndThrowsOnFailure(): void
    {
        $missingOrder = new SetcardGateway($this->config());
        try {
            $missingOrder->reversal(new ReversalRequest(
                referenceTransactionId: '56947389257843907574',
            ));
            $this->fail('Reversal orderId is required.');
        } catch (ReversalException) {
        }

        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 'PAY00026',
                    'errorMessage' => 'Teknik iptal gönderebilme süresini aştınız, işlem iptal edilemez.',
                    'responseData' => [],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->expectException(ReversalException::class);
        $gateway->reversal(new ReversalRequest(
            referenceTransactionId: '56947389257843907574',
            orderId: 'order-1001',
        ));
    }

    public function testPaymentClientReversalUsesSetcard(): void
    {
        $client = PaymentClient::setcard($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 0,
                    'errorMessage' => '',
                    'responseData' => [
                        'ReferenceNumber' => '72134386851555600656',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $client->reversal(new ReversalRequest(
            referenceTransactionId: '56947389257843907574',
            orderId: 'order-1001',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('reversed', $response->status->value);
    }

    public function testQueryDetailedReturnsAmountsAndRefunds(): void
    {
        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'TransactionAmount' => 67.00,
                        'RefundTransactionAmount' => 12.00,
                        'NetTransactionAmount' => 55.00,
                        'TransactionStatus' => 'Approved',
                        'TransactionStatusDetail' => '',
                        'RefundTransactionList' => [
                            [
                                'referenceNumber' => '49157180254023272556',
                                'amount' => 5.50,
                                'transactionDate' => '2021-12-11T14:45:19.113',
                            ],
                            [
                                'referenceNumber' => '82086717851813344981',
                                'amount' => 6.50,
                                'transactionDate' => '2021-12-11T14:58:11.113',
                            ],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->queryDetailed(new QueryDetailedRequest('order-1001'));

        $this->assertTrue($response->success);
        $this->assertFalse($response->pending);
        $this->assertSame('paid', $response->status);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertSame(6700, $response->transactionAmount);
        $this->assertSame(1200, $response->refundTransactionAmount);
        $this->assertSame(5500, $response->netTransactionAmount);
        $this->assertCount(2, $response->refunds);
        $this->assertSame('49157180254023272556', $response->refunds[0]['referenceNumber']);
        $this->assertSame(550, $response->refunds[0]['amount']);
        $this->assertSame('2021-12-11T14:45:19.113', $response->refunds[0]['transactionDate']);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQueryDetailed',
            (string) $request->getUri(),
        );
        $this->assertSame('111111', $payload['Merchantid']);
        $this->assertSame('55555555', $payload['Terminalid']);
        $this->assertSame('order-1001', $payload['Orderid']);
        $this->assertArrayNotHasKey('Amount', $payload);
        $this->assertSame(
            (new SetcardHash())->generateFrom(['111111', '55555555', 'order-1001', 'store-key']),
            $payload['Hash'],
        );
    }

    public function testQueryDetailedTreatsCancelledAsSuccessAndPay00001AsPending(): void
    {
        $cancelled = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'TransactionAmount' => 43.87,
                        'RefundTransactionAmount' => 43.87,
                        'NetTransactionAmount' => 0,
                        'TransactionStatus' => 'Cancelled',
                        'TransactionStatusDetail' => '',
                        'RefundTransactionList' => [],
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $cancelledResponse = $cancelled->queryDetailed(new QueryDetailedRequest('order-1001'));
        $this->assertTrue($cancelledResponse->success);
        $this->assertSame('cancelled', $cancelledResponse->status);
        $this->assertSame(0, $cancelledResponse->netTransactionAmount);

        $pending = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 'PAY00001',
                    'errorMessage' => 'Ödeme kaydı bulunamadı',
                    'responseData' => [],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $pendingResponse = $pending->queryDetailed(new QueryDetailedRequest('order-1001'));
        $this->assertFalse($pendingResponse->success);
        $this->assertTrue($pendingResponse->pending);
        $this->assertSame('pending', $pendingResponse->status);
    }

    public function testQueryDetailedRequiresOrderIdAndThrowsOnErrorStatus(): void
    {
        $missingOrder = new SetcardGateway($this->config());
        try {
            $missingOrder->queryDetailed(new QueryDetailedRequest(''));
            $this->fail('OrderQueryDetailed orderId is required.');
        } catch (QueryException) {
        }

        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'TransactionStatus' => 'Error',
                        'TransactionStatusDetail' => 'Yetersiz bakiye',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->queryDetailed(new QueryDetailedRequest('order-1001'));
    }

    public function testPaymentClientQueryDetailedUsesSetcard(): void
    {
        $client = PaymentClient::setcard($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => 0,
                    'errorMessage' => '',
                    'responseData' => [
                        'TransactionAmount' => 43.87,
                        'RefundTransactionAmount' => 0,
                        'NetTransactionAmount' => 43.87,
                        'TransactionStatus' => 'Approved',
                        'TransactionStatusDetail' => '',
                        'RefundTransactionList' => [],
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $client->queryDetailed(new QueryDetailedRequest('order-1001'));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertSame(4387, $response->transactionAmount);
    }

    public function testCreatePaymentFormBuildsHashedAutoSubmitFields(): void
    {
        $gateway = new SetcardGateway($this->config());
        $response = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 4387,
            order: new Order('order-1001'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/error',
            clientIp: '192.168.1.1',
            customerEmail: 'test@test.com',
        ));

        $this->assertSame('https://setcard.com.tr/qrGate', $response->action);
        $this->assertSame('order-1001', $response->orderId);
        $this->assertSame(4387, $response->amount);
        $this->assertSame('111111', $response->fields['merchantid']);
        $this->assertSame('55555555', $response->fields['terminalid']);
        $this->assertSame('43.87', $response->fields['amount']);
        $this->assertSame('https://www.store.com/success', $response->fields['successurl']);
        $this->assertSame('https://www.store.com/error', $response->fields['errorurl']);
        $this->assertSame('192.168.1.1', $response->fields['customeripaddress']);
        $this->assertSame('test@test.com', $response->fields['customeremail']);
        $this->assertSame(
            (new SetcardHash())->generateFrom([
                '111111',
                '55555555',
                'order-1001',
                '43.87',
                'https://www.store.com/success',
                'https://www.store.com/error',
                'store-key',
            ]),
            $response->fields['hash'],
        );
        $this->assertStringContainsString('action="https://setcard.com.tr/qrGate"', $response->html);
        $this->assertStringContainsString('name="hash"', $response->html);
        $this->assertStringNotContainsString('store-key', $response->html);
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithOrderQuery(): void
    {
        $hash = (new SetcardHash())->generateFrom([
            '111111',
            '55555555',
            'Approved',
            'order-1001',
            '56947389257843907574',
            '20211211 14:45:19',
            'store-key',
        ]);

        $gateway = new SetcardGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'application/json'], json_encode([
                    'errorCode' => '0',
                    'errorMessage' => '',
                    'responseData' => [
                        'orderstatus' => 'Approved',
                        'transactionid' => '56947389257843907574',
                        'errorcode' => '',
                        'errormessage' => '',
                    ],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'response' => 'Approved',
                'orderid' => 'order-1001',
                'transactionid' => '56947389257843907574',
                'transactiondate' => '20211211 14:45:19',
                'hash' => $hash,
            ],
            orderId: 'order-1001',
            amount: 4387,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('56947389257843907574', $response->transactionId);
        $this->assertSame('order-1001', $response->orderId);

        $request = $this->history[0]['request'];
        $payload = json_decode((string) $request->getBody(), true);
        $this->assertSame(
            'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
            (string) $request->getUri(),
        );
        $this->assertSame('order-1001', $payload['orderid']);
        $this->assertSame('43.87', $payload['amount']);
    }

    public function testVerifyPaymentFormRejectsBadHashAndFailedCallback(): void
    {
        $gateway = new SetcardGateway($this->config());

        try {
            $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
                payload: [
                    'response' => 'Approved',
                    'orderid' => 'order-1001',
                    'transactionid' => '56947389257843907574',
                    'transactiondate' => '20211211 14:45:19',
                    'hash' => 'invalid-hash',
                ],
                orderId: 'order-1001',
                amount: 4387,
            ));
            $this->fail('Invalid callback hash must fail.');
        } catch (VerificationException) {
        }

        $this->expectException(VerificationException::class);
        $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [
                'response' => 'Error',
                'orderid' => 'order-1001',
                'errorcode' => 'PAY00009',
                'errormessage' => 'Yetersiz bakiye',
            ],
            orderId: 'order-1001',
            amount: 4387,
        ));
    }

    public function testPaymentClientPaymentFormUsesSetcard(): void
    {
        $client = PaymentClient::setcard($this->config());
        $form = $client->createPaymentForm(new PaymentFormRequest(
            amount: 4387,
            order: new Order('order-1001'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/error',
        ));

        $this->assertSame('order-1001', $form->orderId);
        $this->assertArrayNotHasKey('customeremail', $form->fields);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '111111',
            'terminal_id' => '55555555',
            'store_key' => 'store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(SetcardGateway $gateway): array
    {
        $property = new \ReflectionProperty(SetcardGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }

    /**
     * @param list<Response> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack]);
    }
}
