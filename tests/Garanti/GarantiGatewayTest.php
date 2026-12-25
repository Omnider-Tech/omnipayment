<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Garanti;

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
use OmniPayment\Gateways\Garanti\GarantiGateway;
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
use OmniPayment\Support\Hash\GarantiHash;
use PHPUnit\Framework\TestCase;

final class GarantiGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new GarantiGateway([
            'merchant_id' => '7000679',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new GarantiGateway($this->config([
            'payment_url' => 'http://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine',
        ]));
    }

    public function testTestModeSelectsGarantiTestEndpoints(): void
    {
        $gateway = new GarantiGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('garanti', $gateway->name());
        $this->assertSame('https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine', $endpoints['payment']);
        $this->assertSame('https://sanalposprovtest.garantibbva.com.tr/VPServlet', $endpoints['api']);
    }

    public function testLiveModeSelectsGarantiLiveEndpoints(): void
    {
        $gateway = new GarantiGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://sanalposprov.garanti.com.tr/servlet/gt3dengine', $endpoints['payment']);
        $this->assertSame('https://sanalposprov.garanti.com.tr/VPServlet', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesGaranti(): void
    {
        $client = PaymentClient::make('garanti', $this->config());

        $this->assertSame('garanti', $client->gateway()->name());
        $this->assertSame('garanti', PaymentClient::garanti($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormSignsHostingFieldsWithoutCardOrPassword(): void
    {
        $form = (new GarantiGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine', $form->action);
        $this->assertSame('SIP-10045', $form->fields['orderid']);
        $this->assertSame('3D_OOS_PAY', $form->fields['secure3dsecuritylevel']);
        $this->assertSame('sales', $form->fields['txntype']);
        $this->assertSame('14990', $form->fields['txnamount']);
        $this->assertSame('949', $form->fields['txncurrencycode']);
        $this->assertSame('PROVAUT', $form->fields['terminalprovuserid']);
        $this->assertSame('GARANTI', $form->fields['terminaluserid']);
        $this->assertArrayNotHasKey('password', $form->fields);
        $this->assertArrayNotHasKey('store_key', $form->fields);
        $this->assertArrayNotHasKey('cardnumber', $form->fields);
        $this->assertSame(
            (new GarantiHash())->generateForm($form->fields, 'test-store-key', 'test-password'),
            $form->fields['secure3dhash'],
        );
        $this->assertStringNotContainsString('test-password', $form->html);
        $this->assertStringNotContainsString('test-store-key', $form->html);
    }

    public function testCreatePaymentFormMapsUsdTlAndRub(): void
    {
        $usd = (new GarantiGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'USD',
        ));
        $tl = (new GarantiGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));
        $rub = (new GarantiGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-RUB'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'RUB',
        ));

        $this->assertSame('840', $usd->fields['txncurrencycode']);
        $this->assertSame('949', $tl->fields['txncurrencycode']);
        $this->assertSame('810', $rub->fields['txncurrencycode']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        (new GarantiGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-CHF'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new GarantiGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('3', $response->raw['fields']['txninstallmentcount'] ?? null);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new GarantiGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testPreAuthBuildsPreAuthForm(): void
    {
        $response = (new GarantiGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->preAuth(new PreAuthRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('preauth', $response->raw['fields']['txntype'] ?? null);
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('P12345', $response->authCode);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<Type>orderinq</Type>', $body);
        $this->assertStringContainsString('<OrderID>SIP-10045</OrderID>', $body);
        $this->assertSame('https://sanalposprovtest.garantibbva.com.tr/VPServlet', (string) $this->history[0]['request']->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['hash'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new GarantiGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedCallback(): void
    {
        $response = (new GarantiGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'procreturncode' => '05',
                'mdstatus' => '0',
                'errmsg' => 'Declined',
            ]),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
        $this->assertSame('05', $response->resultCode);
    }

    public function testVerifyPaymentFormRejectsAmountMismatch(): void
    {
        $this->expectException(VerificationException::class);
        (new GarantiGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(['txnamount' => '100']),
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormFallsBackToQueryWhenPayloadEmpty(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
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

    public function testQueryReadsPaidSale(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $this->assertSame(14990, $query->transactions[0]['amount'] ?? null);
    }

    public function testCancelQueriesThenPostsVoid(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('<Type>orderinq</Type>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<Type>void</Type>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<ProvUserID>PROVRFN</ProvUserID>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<OriginalRetrefNum>123456789012</OriginalRetrefNum>', (string) $this->history[1]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('<Type>refund</Type>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<Amount>14990</Amount>', (string) $this->history[1]['request']->getBody());
    }

    public function testPartialRefundSendsRequestedAmount(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 5000,
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('<Amount>5000</Amount>', (string) $this->history[1]['request']->getBody());
    }

    public function testCapturePostsPostAuth(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml('WAITINGPOSTAUTH', '0', '14990')),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Captured, $response->status);
        $this->assertStringContainsString('<Type>postauth</Type>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<ProvUserID>PROVAUT</ProvUserID>', (string) $this->history[1]['request']->getBody());
    }

    public function testRefundFailureThrows(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->failedXml()),
            ]),
        ]);

        $this->expectException(RefundException::class);
        $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testCancelFailureThrows(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->failedXml()),
            ]),
        ]);

        $this->expectException(CancelException::class);
        $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
    }

    public function testQueryAmountMismatchThrows(): void
    {
        $gateway = new GarantiGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 100,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '7000679',
            'terminal_id' => '30691297',
            'password' => 'test-password',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedCallback(array $overrides = []): array
    {
        $payload = $overrides + [
            'terminalmerchantid' => '7000679',
            'clientid' => '30691297',
            'oid' => 'SIP-10045',
            'orderid' => 'SIP-10045',
            'txnamount' => '14990',
            'procreturncode' => '00',
            'mdstatus' => '1',
            'authcode' => 'P12345',
            'hostrefnum' => '123456789012',
            'response' => 'Approved',
            'cavv' => 'cavv',
            'eci' => '02',
            'md' => 'md',
            'rnd' => 'rnd1',
            'txninstallmentcount' => '',
            'txntype' => 'sales',
            'hashparams' => 'clientid:oid:authcode:procreturncode:response:mdstatus:cavv:eci:md:rnd:',
        ];
        $payload['hash'] = (new GarantiHash())->generateCallback(
            $payload,
            $payload['hashparams'],
            'test-store-key',
        );

        return $payload;
    }

    private function queryXml(string $status = 'APPROVED', string $authAmount = '14990', string $preAuthAmount = '0'): string
    {
        return '<GVPSResponse><Order><OrderID>SIP-10045</OrderID><OrderInqResult>'
            . '<ChargeType>SALES</ChargeType><PreAuthAmount>' . $preAuthAmount . '</PreAuthAmount>'
            . '<AuthAmount>' . $authAmount . '</AuthAmount><Status>' . $status . '</Status>'
            . '<Code>00</Code><RetrefNum>123456789012</RetrefNum><AuthCode>P12345</AuthCode>'
            . '</OrderInqResult></Order><Transaction><Response><Code>00</Code><Message>Approved</Message></Response>'
            . '<RetrefNum>123456789012</RetrefNum><AuthCode>P12345</AuthCode></Transaction></GVPSResponse>';
    }

    private function approvedXml(): string
    {
        return '<GVPSResponse><Order><OrderID>SIP-10045</OrderID></Order><Transaction>'
            . '<Response><Code>00</Code><Message>Approved</Message></Response>'
            . '<RetrefNum>123456789012</RetrefNum><AuthCode>P12345</AuthCode></Transaction></GVPSResponse>';
    }

    private function failedXml(): string
    {
        return '<GVPSResponse><Order><OrderID>SIP-10045</OrderID></Order><Transaction>'
            . '<Response><Code>05</Code><ErrorMsg>Declined</ErrorMsg></Response></Transaction></GVPSResponse>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(GarantiGateway $gateway): array
    {
        $property = new \ReflectionProperty(GarantiGateway::class, 'endpoints');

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
