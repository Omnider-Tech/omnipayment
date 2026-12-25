<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Kuveyt;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Kuveyt\KuveytGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\KuveytHash;
use PHPUnit\Framework\TestCase;

final class KuveytGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new KuveytGateway(['merchant_id' => '496']);
    }

    public function testTestModeSelectsKuveytTestEndpoints(): void
    {
        $gateway = new KuveytGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('kuveyt', $gateway->name());
        $this->assertSame('https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home', $endpoints['payment']);
        $this->assertStringContainsString('VirtualPosService.svc/Basic', $endpoints['query']);
    }

    public function testPaymentClientFactoryUsesKuveyt(): void
    {
        $this->assertSame('kuveyt', PaymentClient::make('kuveyt', $this->config())->gateway()->name());
        $this->assertSame('kuveyt', PaymentClient::kuveyt($this->config())->gateway()->name());
    }

    public function testCreateThreeDFormPostsXmlAndReturnsBankHtml(): void
    {
        $gateway = new KuveytGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/html'], '<html><form>3d</form></html>'),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertStringContainsString('<form>3d</form>', $form->html);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<MerchantOrderId>SIP-10045</MerchantOrderId>', $body);
        $this->assertStringContainsString('<Amount>14990</Amount>', $body);
        $this->assertStringContainsString('<CurrencyCode>0949</CurrencyCode>', $body);
        $this->assertStringContainsString('<CardNumber>5188961939192544</CardNumber>', $body);
        $this->assertStringNotContainsString('api123', $body);
        $this->assertSame(
            'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home/ThreeDModelPayGate',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testCreateThreeDFormMapsUsdAndTl(): void
    {
        $gateway = new KuveytGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/html'], '<html><form>3d</form></html>'),
                new Response(200, ['Content-Type' => 'text/html'], '<html><form>3d</form></html>'),
            ]),
        ]);

        $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-USD'),
            currency: 'USD',
        ));
        $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-TL'),
            currency: 'TL',
        ));

        $this->assertStringContainsString('<CurrencyCode>0840</CurrencyCode>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<CurrencyCode>0949</CurrencyCode>', (string) $this->history[1]['request']->getBody());
    }

    public function testCreateThreeDFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(GatewayException::class);
        (new KuveytGateway($this->config()))->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-GBP'),
            currency: 'GBP',
        ));
    }

    public function testVerifyAcceptsSignedAuthenticationResponse(): void
    {
        $response = (new KuveytGateway($this->config()))->verify(new VerifyRequest(
            payload: ['AuthenticationResponse' => urlencode($this->callbackXml())],
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('MD-VALUE', $response->mpiTransactionId);
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $xml = str_replace(
            (new KuveytHash())->generateCallback('SIP-10045', '00', '40790217', 'api123'),
            'invalid',
            $this->callbackXml(),
        );

        $this->expectException(VerificationException::class);
        (new KuveytGateway($this->config()))->verify(new VerifyRequest(
            payload: ['AuthenticationResponse' => $xml],
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testPayCompletesProvisionWithMd(): void
    {
        $gateway = new KuveytGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml('<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><ResponseMessage>OTORIZASYON VERILDI</ResponseMessage><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>40790217</OrderId><ProvisionNumber>412371</ProvisionNumber><RRN>035617458943</RRN><Stan>458943</Stan></VPosTransactionResponseContract>'),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            mpiTransactionId: 'MD-VALUE',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('412371', $response->authCode);
        $this->assertStringContainsString('<Data>MD-VALUE</Data>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('ThreeDModelProvisionGate', (string) $this->history[0]['request']->getUri());
    }

    public function testPayRequiresThreeDOrNonSecureFlag(): void
    {
        $this->expectException(PaymentException::class);
        (new KuveytGateway($this->config()))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
        ));
    }

    public function testQueryReadsPaidSale(): void
    {
        $gateway = new KuveytGateway($this->config(), [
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
        $this->assertStringContainsString('GetMerchantOrderDetail', (string) $this->history[0]['request']->getBody());
    }

    public function testCancelQueriesThenPostsSaleReversal(): void
    {
        $gateway = new KuveytGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->soapResult('SaleReversal')),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('SaleReversal', (string) $this->history[1]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new KuveytGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->soapResult('DrawBack')),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('<ser:Amount>14990</ser:Amount>', (string) $this->history[1]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '496',
            'customer_id' => '400235',
            'username' => 'apitest',
            'password' => 'api123',
            'test_mode' => true,
        ];
    }

    private function callbackXml(): string
    {
        $hash = (new KuveytHash())->generateCallback('SIP-10045', '00', '40790217', 'api123');

        return '<VPosTransactionResponseContract><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>40790217</OrderId><ResponseCode>00</ResponseCode><ResponseMessage>Kart dogrulandi.</ResponseMessage><HashData>' . $hash . '</HashData><MD>MD-VALUE</MD><VPosMessage><Amount>14990</Amount><MerchantOrderId>SIP-10045</MerchantOrderId></VPosMessage></VPosTransactionResponseContract>';
    }

    private function queryXml(): string
    {
        return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><GetMerchantOrderDetailResponse><GetMerchantOrderDetailResult><Value><OrderContract><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>40790217</OrderId><FirstAmount>14990</FirstAmount><LastOrderStatus>1</LastOrderStatus><ResponseCode>00</ResponseCode><ProvNumber>412371</ProvNumber><RRN>035617458943</RRN><Stan>458943</Stan></OrderContract></Value></GetMerchantOrderDetailResult></GetMerchantOrderDetailResponse></s:Body></s:Envelope>';
    }

    private function soapResult(string $operation): string
    {
        return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><' . $operation . 'Response><' . $operation . 'Result><Value><ResponseCode>00</ResponseCode><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>40790217</OrderId><ProvisionNumber>412371</ProvisionNumber><RRN>035617458943</RRN><Stan>458943</Stan></Value></' . $operation . 'Result></' . $operation . 'Response></s:Body></s:Envelope>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(KuveytGateway $gateway): array
    {
        $property = new \ReflectionProperty(KuveytGateway::class, 'endpoints');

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
