<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Yapikredi;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Gateways\PosNet\PosNetGateway;
use OmniPayment\Gateways\Yapikredi\YapikrediGateway;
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
use OmniPayment\Support\Hash\PosNetHash;
use PHPUnit\Framework\TestCase;

final class YapikrediGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new YapikrediGateway(['merchant_id' => '6706598320']);
    }

    public function testTestModeSelectsYapiKrediEndpoints(): void
    {
        $gateway = new YapikrediGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('yapikredi', $gateway->name());
        $this->assertSame('https://setmpos.ykb.com/PosnetWebService/XML', $endpoints['api']);
        $this->assertSame('https://setmpos.ykb.com/3DSWebService/YKBPaymentService', $endpoints['gateway_3d']);
    }

    public function testLiveModeSelectsYapiKrediLiveEndpoints(): void
    {
        $endpoints = $this->endpointsOf(new YapikrediGateway($this->config(['test_mode' => false])));

        $this->assertSame('https://posnet.yapikredi.com.tr/PosnetWebService/XML', $endpoints['api']);
        $this->assertSame('https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService', $endpoints['gateway_3d']);
    }

    public function testPaymentClientFactoryUsesYapikredi(): void
    {
        $this->assertSame('yapikredi', PaymentClient::make('yapikredi', $this->config())->gateway()->name());
        $this->assertSame('yapikredi', PaymentClient::yapikredi($this->config())->gateway()->name());
    }

    public function testCreateThreeDFormEncryptsCardAndBuildsForm(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->xml($this->oosXml())]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));

        $this->assertSame('https://setmpos.ykb.com/3DSWebService/YKBPaymentService', $form->acsUrl);
        $this->assertSame('DATA1', $form->fields['posnetData']);
        $this->assertSame('DATA2', $form->fields['posnetData2']);
        $this->assertSame('SIGN1', $form->fields['digest']);
        $body = urldecode((string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<XID>000000000000SIP10045</XID>', $body);
        $this->assertStringContainsString('<amount>14990</amount>', $body);
        $this->assertStringContainsString('<currencyCode>TL</currencyCode>', $body);
        $this->assertStringContainsString('<expDate>3012</expDate>', $body);
        $this->assertStringContainsString('<ccno>5400637500005263</ccno>', $body);
        $this->assertSame('[redacted]', $form->raw['fields']['posnetData'] ?? null);
    }

    public function testCreatePaymentFormOmitsCardForOos(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->xml($this->oosXml(''))]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('', $form->fields['posnetData2']);
        $this->assertStringNotContainsString('<ccno>', urldecode((string) $this->history[0]['request']->getBody()));
    }

    public function testPayReturnsPendingForm(): void
    {
        $gateway = new YapikrediGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ]), [
            'guzzle' => $this->guzzle([$this->xml($this->oosXml())]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
    }

    public function testNonSecurePaySendsSaleXml(): void
    {
        $gateway = new YapikrediGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([$this->xml($this->approvedXml())]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('HLK1', $response->transactionId);
        $body = urldecode((string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<sale>', $body);
        $this->assertStringContainsString('<orderID>000000000000SIP10045</orderID>', $body);
    }

    public function testVerifyResolvesThenFinancializesThenQueries(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->resolveXml()),
                $this->xml($this->approvedXml()),
                $this->xml($this->agreementXml()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: $this->callbackPayload(),
            verifyEnrollmentRequestId: 'SIP10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertStringContainsString('oosResolveMerchantData', urldecode((string) $this->history[0]['request']->getBody()));
        $this->assertStringContainsString('oosTranData', urldecode((string) $this->history[1]['request']->getBody()));
        $this->assertStringContainsString('TDSC000000000000SIP10045', urldecode((string) $this->history[2]['request']->getBody()));
    }

    public function testVerifyPaymentFormQueriesWhenPayloadIsEmpty(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->xml($this->agreementXml())]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: [],
            orderId: 'SIP10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
    }

    public function testQueryCancelRefundAndCapture(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->agreementXml()),
                $this->xml($this->agreementXml()),
                $this->xml($this->approvedXml()),
                $this->xml($this->agreementXml()),
                $this->xml($this->agreementXml()),
                $this->xml($this->approvedXml()),
                $this->xml($this->agreementXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(orderId: 'SIP10045', amount: 14990));
        $this->assertTrue($query->success);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP10045'));
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);
        $this->assertStringContainsString('<reverse>', urldecode((string) $this->history[2]['request']->getBody()));

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP10045'));
        $this->assertSame(TransactionStatus::Refunded, $refund->status);
        $this->assertStringContainsString('<return>', urldecode((string) $this->history[5]['request']->getBody()));

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP10045', amount: 14990));
        $this->assertSame(TransactionStatus::Captured, $capture->status);
        $this->assertStringContainsString('<capt>', urldecode((string) $this->history[7]['request']->getBody()));
    }

    public function testPartialRefundSendsAmount(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->agreementXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP10045',
            amount: 5000,
        ));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('<amount>5000</amount>', urldecode((string) $this->history[1]['request']->getBody()));
    }

    public function testPreAuthBuildsAuthEncryption(): void
    {
        $gateway = new YapikrediGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ]), [
            'guzzle' => $this->guzzle([$this->xml($this->oosXml())]),
        ]);

        $response = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertStringContainsString('<tranType>Auth</tranType>', urldecode((string) $this->history[0]['request']->getBody()));
    }

    public function testQueryRejectsAmountMismatch(): void
    {
        $gateway = new YapikrediGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->xml($this->agreementXml())]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(orderId: 'SIP10045', amount: 100));
    }

    public function testCreateThreeDFormRejectsHttpReturnUrl(): void
    {
        $this->expectException(PaymentException::class);
        (new YapikrediGateway($this->config()))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'http://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '6706598320',
            'terminal_id' => '67005551',
            'posnet_id' => '9644',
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
    private function callbackPayload(): array
    {
        return [
            'MerchantPacket' => 'MERCH',
            'BankPacket' => 'BANK',
            'Sign' => 'SIGNCB',
            'Xid' => '000000000000SIP10045',
            'Amount' => '14990',
        ];
    }

    private function oosXml(string $data2 = 'DATA2'): string
    {
        return '<posnetResponse><approved>1</approved><oosRequestDataResponse><data1>DATA1</data1><data2>' . $data2 . '</data2><sign>SIGN1</sign></oosRequestDataResponse></posnetResponse>';
    }

    private function resolveXml(): string
    {
        $mac = (new PosNetHash())->responseMac('1', '000000000000SIP10045', '14990', 'TL', '6706598320', '10,10,10,10,10,10,10,10', '67005551');

        return '<posnetResponse><approved>1</approved><oosResolveMerchantDataResponse><xid>000000000000SIP10045</xid><amount>14990</amount><currency>TL</currency><mdStatus>1</mdStatus><mac>' . $mac . '</mac></oosResolveMerchantDataResponse></posnetResponse>';
    }

    private function approvedXml(): string
    {
        return '<posnetResponse><approved>1</approved><hostlogkey>HLK1</hostlogkey><authCode>123456</authCode></posnetResponse>';
    }

    private function agreementXml(): string
    {
        return '<posnetResponse><approved>1</approved><transactions><transaction><orderID>TDSC000000000000SIP10045</orderID><amount>14990</amount><currencyCode>TL</currencyCode><authCode>123456</authCode><state>Sale</state><txnStatus>1</txnStatus><hostLogKey>HLK1</hostLogKey></transaction></transactions></posnetResponse>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(YapikrediGateway $gateway): array
    {
        $property = new \ReflectionProperty(PosNetGateway::class, 'endpoints');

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
