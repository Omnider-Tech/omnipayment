<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Moka;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Moka\MokaCurrency;
use OmniPayment\Gateways\Moka\MokaGateway;
use OmniPayment\Gateways\Moka\Support\MokaJson;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\MokaHash;
use PHPUnit\Framework\TestCase;

final class MokaGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new MokaGateway(['dealer_code' => '250']);
    }

    public function testTestModeSelectsMokaEndpoints(): void
    {
        $gateway = new MokaGateway($this->config());
        $this->assertSame('moka', $gateway->name());
        $this->assertSame('https://service.refmokaunited.com', $this->prop($gateway, 'apiBase'));
        $this->assertSame('https://clientwebpos.refmokaunited.com', $this->prop($gateway, 'webPosBase'));
    }

    public function testPaymentClientFactoryUsesMoka(): void
    {
        $this->assertSame('moka', PaymentClient::make('moka', $this->config())->gateway()->name());
        $this->assertSame('moka', PaymentClient::moka($this->config())->gateway()->name());
    }

    public function testCurrencyMapsTryToTl(): void
    {
        $this->assertSame('TL', MokaCurrency::tryFromRequest('TRY')?->value);
        $this->assertSame('USD', MokaCurrency::tryFromRequest('USD')?->value);
        $this->assertNull(MokaCurrency::tryFromRequest('JPY'));
    }

    public function testRedirectUrlsMustBeMokaHosts(): void
    {
        $this->assertTrue(MokaJson::isMokaUrl('https://service.refmokaunited.com/PaymentDealerThreeDProcess?threeDTrxCode=abc'));
        $this->assertTrue(MokaJson::isMokaUrl('https://clientwebpos.refmokaunited.com/commonpaymentpage/x'));
        $this->assertTrue(MokaJson::isMokaUrl('https://service.mokaunited.com/PaymentDealerThreeDProcess'));
        $this->assertTrue(MokaJson::isMokaUrl('https://service.refmoka.com/PaymentDealerThreeDProcess'));
        $this->assertFalse(MokaJson::isMokaUrl('https://evil.example/pay'));
        $this->assertFalse(MokaJson::isMokaUrl('http://service.refmokaunited.com/PaymentDealerThreeDProcess'));
    }

    public function testCheckKeyAndOfficialCallbackHashes(): void
    {
        $hash = new MokaHash();
        $this->assertSame(
            hash('sha256', '250MKtestuserPDKLRSMGLSX'),
            $hash->checkKey('250', 'testuser', 'KLRSMGLSX'),
        );
        $code = '9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC';
        $this->assertSame('cdb7869505bdaaac2f4c891fc9ed889885fd7a0c880127ab5d508883efa3ee83', $hash->callback($code, true));
        $this->assertSame('acc929d261fdbf9c41de3db1ae854b1ee1e46344fad0292fd4bbbc43d094c2a3', $hash->callback($code, false));
        $this->assertTrue($hash->verifyCallback($code, 'cdb7869505bdaaac2f4c891fc9ed889885fd7a0c880127ab5d508883efa3ee83'));
        $this->assertFalse($hash->verifyCallback($code, 'acc929d261fdbf9c41de3db1ae854b1ee1e46344fad0292fd4bbbc43d094c2a3'));
        $this->assertNull($hash->verifyCallback($code, 'deadbeef'));
    }

    public function testNonSecurePayChargesCard(): void
    {
        $gateway = new MokaGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'IsSuccessful' => true,
                        'VirtualPosOrderId' => 'ORDER-17131QMlH04026199',
                    ],
                ]),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 2750,
            card: $this->card(),
            order: new Order('SIP-10045'),
            clientIp: '195.155.96.234',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('ORDER-17131QMlH04026199', $response->transactionId);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(27.5, $payload['PaymentDealerRequest']['Amount']);
        $this->assertSame('TL', $payload['PaymentDealerRequest']['Currency']);
        $this->assertSame('SIP-10045', $payload['PaymentDealerRequest']['OtherTrxCode']);
        $this->assertSame(
            (new MokaHash())->checkKey('250', 'testuser', 'secret'),
            $payload['PaymentDealerAuthentication']['CheckKey'],
        );
        $this->assertStringContainsString('/PaymentDealer/DoDirectPayment', (string) $this->history[0]['request']->getUri());
        $this->assertArrayNotHasKey('CardNumber', $response->raw['Data'] ?? []);
    }

    public function testCreateThreeDFormReturnsRedirectAndCodeForHash(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'Url' => 'https://service.refmokaunited.com/PaymentDealerThreeDProcess?threeDTrxCode=abc',
                        'CodeForHash' => '9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC',
                    ],
                ]),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 2750,
            card: $this->card(),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            order: new Order('SIP-10045'),
            clientIp: '195.155.96.234',
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC', $form->verifyEnrollmentRequestId);
        $this->assertStringContainsString('PaymentDealerThreeDProcess', $form->html);
        $this->assertStringContainsString('/PaymentDealer/DoDirectPaymentThreeD', (string) $this->history[0]['request']->getUri());
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(1, $payload['PaymentDealerRequest']['ReturnHash']);
    }

    public function testVerifyAcceptsSuccessfulCallbackHash(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'IsSuccessful' => true,
                        'PaymentDetail' => [
                            'Amount' => 27.50,
                            'PaymentStatus' => 2,
                            'TrxStatus' => 1,
                            'OtherTrxCode' => 'SIP-10045',
                        ],
                        'PaymentTrxDetailList' => [
                            ['VirtualPosOrderId' => 'ORDER-17131QQFG04026575', 'TrxType' => 2, 'TrxStatus' => 1],
                        ],
                    ],
                ]),
            ]),
        ]);

        $verify = $gateway->verify(new VerifyRequest(
            payload: [
                'hashValue' => 'cdb7869505bdaaac2f4c891fc9ed889885fd7a0c880127ab5d508883efa3ee83',
                'trxCode' => 'ORDER-17131QQFG04026575',
                'OtherTrxCode' => 'SIP-10045',
            ],
            verifyEnrollmentRequestId: '9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC',
            amount: 2750,
        ));

        $this->assertTrue($verify->success);
        $this->assertSame('ORDER-17131QQFG04026575', $verify->mpiTransactionId);
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $this->expectException(VerificationException::class);
        (new MokaGateway($this->config()))->verify(new VerifyRequest(
            payload: ['hashValue' => '00'],
            verifyEnrollmentRequestId: '9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC',
            amount: 2750,
        ));
    }

    public function testCreatePaymentFormUsesHostedPage(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'Url' => 'https://clientwebpos.refmokaunited.com/commonpaymentpage/b078b5b7-ed93-4b59-9eaf-e1a30536ef85',
                        'CodeForHash' => '9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC',
                    ],
                ]),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 18500,
            order: new Order('SIP-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));

        $this->assertSame('9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC', $form->fields['CodeForHash']);
        $this->assertStringContainsString('/Api/WebPos/CreateWebPosRequest', (string) $this->history[0]['request']->getUri());
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(1, $payload['WebPosRequest']['ClientWebPosTypeId']);
        $this->assertEquals(185.0, $payload['WebPosRequest']['Amount']);
    }

    public function testQueryReadsPaymentDetail(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'IsSuccessful' => true,
                        'PaymentDetail' => [
                            'Amount' => 27.50,
                            'PaymentStatus' => 2,
                            'TrxStatus' => 1,
                        ],
                        'PaymentTrxDetailList' => [
                            ['VirtualPosOrderId' => 'ORDER-1', 'TrxType' => 2, 'TrxStatus' => 1],
                        ],
                    ],
                ]),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(orderId: 'SIP-10045', amount: 2750));
        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
    }

    public function testCancelRefundAndCapture(): void
    {
        $ok = $this->json([
            'ResultCode' => 'Success',
            'Data' => ['IsSuccessful' => true, 'ResultCode' => '00', 'RefundRequestId' => '1356'],
        ]);
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([$ok, $ok, $ok]),
        ]);

        $cancel = $gateway->cancel(new CancelRequest(
            referenceTransactionId: 'ORDER-17131QQFG04026575',
            clientIp: '195.155.96.234',
        ));
        $this->assertTrue($cancel->success);

        $refund = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'ORDER-17131QQFG04026575',
            amount: 1425,
        ));
        $this->assertTrue($refund->success);

        $capture = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'ORDER-17131QQFG04026575',
            amount: 2750,
            clientIp: '195.155.96.234',
        ));
        $this->assertTrue($capture->success);
        $this->assertStringContainsString('/PaymentDealer/DoVoid', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/PaymentDealer/DoCreateRefundRequest', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('/PaymentDealer/DoCapture', (string) $this->history[2]['request']->getUri());
    }

    public function testQueryInstallmentsUsesCalcPaymentAmount(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => ['IsSuccessful' => true, 'PaymentAmount' => 27.50],
                ]),
            ]),
        ]);

        $result = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 2750,
            card: $this->card(),
            installment: 3,
        ));

        $this->assertTrue($result->success);
        $this->assertSame(2750, $result->vftAmount);
        $this->assertStringContainsString('/PaymentDealer/DoCalcPaymentAmount', (string) $this->history[0]['request']->getUri());
    }

    public function testQueryBinUsesBankCardInformationRequest(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'BankName' => 'FINANSBANK',
                        'BinNumber' => '51275411',
                        'CardType' => 'MASTER',
                        'CreditType' => 'CreditCard',
                        'GroupName' => 'CARDFINANS',
                    ],
                ]),
            ]),
        ]);

        $raw = $gateway->queryBin('5127541122223332');
        $this->assertSame('FINANSBANK', $raw['Data']['BankName']);
        $this->assertStringContainsString('/PaymentDealer/GetBankCardInformation', (string) $this->history[0]['request']->getUri());
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('51275411', $body['BankCardInformationRequest']['BinNumber']);
        $this->assertArrayHasKey('PaymentDealerAuthentication', $body);
        $this->assertArrayNotHasKey('PaymentDealerRequest', $body);
    }

    public function testQueryDetailedMapsRefundRows(): void
    {
        $gateway = new MokaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'ResultCode' => 'Success',
                    'Data' => [
                        'IsSuccessful' => true,
                        'PaymentDetail' => [
                            'Amount' => 27.50,
                            'PaymentStatus' => 2,
                            'TrxStatus' => 1,
                        ],
                        'PaymentTrxDetailList' => [
                            ['VirtualPosOrderId' => 'ORDER-1', 'TrxType' => 2, 'TrxStatus' => 1, 'Amount' => 27.50],
                            ['VirtualPosOrderId' => 'ORDER-2', 'TrxType' => 4, 'TrxStatus' => 1, 'Amount' => 10.00, 'TrxDate' => '2026-12-25'],
                        ],
                    ],
                ]),
            ]),
        ]);

        $detail = $gateway->queryDetailed(new QueryDetailedRequest('SIP-10045'));
        $this->assertTrue($detail->success);
        $this->assertSame('refunded', $detail->status);
        $this->assertSame(2750, $detail->transactionAmount);
        $this->assertSame(1000, $detail->refundTransactionAmount);
        $this->assertSame(1750, $detail->netTransactionAmount);
        $this->assertSame('ORDER-2', $detail->refunds[0]['referenceNumber']);
    }

    public function testWebhookAcknowledgementReturnsPlainOk(): void
    {
        $client = PaymentClient::moka($this->config());
        $this->assertSame('OK', $client->webhookAcknowledgement());
        $this->assertSame('', $client->webhookAcknowledgement(false));
        $this->assertSame('text/plain', $client->webhookAcknowledgementContentType());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'dealer_code' => '250',
            'username' => 'testuser',
            'password' => 'secret',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'client_ip' => '195.155.96.234',
            'test_mode' => true,
        ];
    }

    private function card(): Card
    {
        return new Card('5127541122223332', '12', '2030', '000', 'Ali Yilmaz');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function prop(MokaGateway $gateway, string $name): string
    {
        $property = new \ReflectionProperty(MokaGateway::class, $name);

        return (string) $property->getValue($gateway);
    }

    /**
     * @param list<Response> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack, 'http_errors' => false]);
    }
}
