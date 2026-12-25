<?php

declare(strict_types=1);

namespace OmniPayment\Tests\VakifKatilim;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\VakifKatilimHash;
use PHPUnit\Framework\TestCase;

final class VakifKatilimGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new VakifKatilimGateway(['merchant_id' => '100']);
    }

    public function testEndpointsUseCommonPaymentPage(): void
    {
        $gateway = new VakifKatilimGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('vakif_katilim', $gateway->name());
        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage', $endpoints['payment']);
        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesVakifKatilim(): void
    {
        $this->assertSame('vakif_katilim', PaymentClient::make('vakif_katilim', $this->config())->gateway()->name());
        $this->assertSame('vakif_katilim', PaymentClient::vakifKatilim($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormDoesNotIncludeCardOrPlainPassword(): void
    {
        $form = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage', $form->action);
        $this->assertSame('SIP-10045', $form->fields['MerchantOrderId']);
        $this->assertSame('14990', $form->fields['Amount']);
        $this->assertSame('0949', $form->fields['FECCurrencyCode']);
        $this->assertArrayNotHasKey('CardNumber', $form->fields);
        $this->assertArrayNotHasKey('password', $form->fields);
        $this->assertSame((new VakifKatilimHash())->hashedPassword('api-pass'), $form->fields['HashPassword']);
        $this->assertStringNotContainsString('api-pass', $form->html);
    }

    public function testCreatePaymentFormMapsUsdTlAndRub(): void
    {
        $usd = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'USD',
        ));
        $tl = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));
        $rub = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-RUB'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'RUB',
        ));

        $this->assertSame('0840', $usd->fields['FECCurrencyCode']);
        $this->assertSame('0949', $tl->fields['FECCurrencyCode']);
        $this->assertSame('0810', $rub->fields['FECCurrencyCode']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(GatewayException::class);
        (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-CHF'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new VakifKatilimGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new VakifKatilimGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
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
        $this->assertStringContainsString('<MerchantOrderId>SIP-10045</MerchantOrderId>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('SelectOrderByMerchantOrderId', (string) $this->history[0]['request']->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['HashData'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new VakifKatilimGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedCallback(): void
    {
        $response = (new VakifKatilimGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'ResponseCode' => '05',
                'ResponseMessage' => 'Declined',
            ]),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
    }

    public function testQueryReadsPaidSale(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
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

    public function testCancelQueriesThenPostsSaleReversal(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('SaleReversal', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('<OrderId>11830395</OrderId>', (string) $this->history[1]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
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
        $this->assertStringContainsString('DrawBack', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('<Amount>14990</Amount>', (string) $this->history[1]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '100',
            'customer_id' => '200',
            'username' => 'apiuser',
            'password' => 'api-pass',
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
            'ResponseCode' => '00',
            'ResponseMessage' => 'Islem basarili',
            'MerchantOrderId' => 'SIP-10045',
            'OrderId' => '11830395',
            'ProvisionNumber' => 'P12345',
            'RRN' => '123456789012',
            'Stan' => '458943',
        ];
        $payload['HashData'] = (new VakifKatilimHash())->generateCallback(
            $payload['MerchantOrderId'],
            $payload['ResponseCode'],
            $payload['OrderId'],
            'api-pass',
        );

        return $payload;
    }

    private function queryXml(): string
    {
        return '<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><VPosOrderData><OrderContract><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>11830395</OrderId><FirstAmount>14990</FirstAmount><LastOrderStatus>1</LastOrderStatus><ResponseCode>00</ResponseCode><ProvNumber>P12345</ProvNumber><RRN>123456789012</RRN><Stan>458943</Stan></OrderContract></VPosOrderData></VPosTransactionResponseContract>';
    }

    private function approvedXml(): string
    {
        return '<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><ResponseMessage>OK</ResponseMessage><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>11830395</OrderId><ProvisionNumber>P12345</ProvisionNumber><RRN>123456789012</RRN><Stan>458943</Stan><VPosMessage><MerchantOrderId>SIP-10045</MerchantOrderId></VPosMessage></VPosTransactionResponseContract>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(VakifKatilimGateway $gateway): array
    {
        $property = new \ReflectionProperty(VakifKatilimGateway::class, 'endpoints');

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
