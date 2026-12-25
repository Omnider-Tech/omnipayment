<?php

declare(strict_types=1);

namespace OmniPayment\Tests\PayTr;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayTr\PayTrCurrency;
use OmniPayment\Gateways\PayTr\PayTrGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\PayTrHash;
use PHPUnit\Framework\TestCase;

final class PayTrGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new PayTrGateway(['merchant_id' => '100']);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new PayTrGateway($this->config(['api_base_url' => 'http://www.paytr.com']));
    }

    public function testTestModeSelectsPayTrEndpoints(): void
    {
        $gateway = new PayTrGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('paytr', $gateway->name());
        $this->assertSame('https://www.paytr.com', $endpoints['api']);
        $this->assertSame('https://www.paytr.com/odeme', $endpoints['direct']);
    }

    public function testPaymentClientFactoryUsesPayTr(): void
    {
        $this->assertSame('paytr', PaymentClient::make('paytr', $this->config())->gateway()->name());
        $this->assertSame('paytr', PaymentClient::paytr($this->config())->gateway()->name());
    }

    public function testWebhookAcknowledgementReturnsPlainOk(): void
    {
        $client = PaymentClient::paytr($this->config());
        $this->assertSame('OK', $client->webhookAcknowledgement());
        $this->assertSame('', $client->webhookAcknowledgement(false));
        $this->assertSame('text/plain', $client->webhookAcknowledgementContentType());
    }

    public function testCurrencyMapsTryToTl(): void
    {
        $this->assertSame('TL', PayTrCurrency::tryFromRequest('TRY')?->api());
        $this->assertSame('USD', PayTrCurrency::tryFromRequest('USD')?->api());
        $this->assertNull(PayTrCurrency::tryFromRequest('JPY'));
    }

    public function testCreatePaymentFormRequestsIframeToken(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'token' => 'iframe-token']),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            customerEmail: 'buyer@example.com',
        ));

        $this->assertSame('https://www.paytr.com/odeme/guvenli/iframe-token', $form->action);
        $this->assertStringContainsString('iframe-token', $form->html);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('payment_amount=14990', $body);
        $this->assertStringContainsString('merchant_oid=SIP-10045', $body);
        $this->assertStringNotContainsString('merchant-key', $body);
        parse_str($body, $fields);
        $expected = (new PayTrHash())->iframeToken(
            '100',
            '127.0.0.1',
            'SIP-10045',
            'buyer@example.com',
            '14990',
            (string) $fields['user_basket'],
            '0',
            '0',
            'TL',
            '1',
            'merchant-salt',
            'merchant-key',
        );
        $this->assertSame($expected, $fields['paytr_token']);
    }

    public function testCreateThreeDFormBuildsDirectApiPost(): void
    {
        $gateway = new PayTrGateway($this->config());
        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('4355084355084358', '12', '2030', '000', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('https://www.paytr.com/odeme', $form->acsUrl);
        $this->assertSame('149.90', $form->fields['payment_amount']);
        $this->assertSame('0', $form->fields['non_3d']);
        $this->assertSame('4355084355084358', $form->fields['card_number']);
        $this->assertSame(htmlentities(json_encode([['SIP-10045', '149.90', 1]], JSON_THROW_ON_ERROR)), $form->fields['user_basket']);
        $this->assertArrayNotHasKey('merchant_key', $form->fields);
    }

    public function testVerifyAcceptsCallbackHash(): void
    {
        $gateway = new PayTrGateway($this->config());
        $payload = $this->callbackPayload();
        $verify = $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($verify->success);
        $this->assertSame('SIP-10045', $verify->mpiTransactionId);
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $gateway = new PayTrGateway($this->config());
        $payload = $this->callbackPayload();
        $payload['hash'] = 'bad';

        $this->expectException(VerificationException::class);
        $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormQueriesAfterCallback(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'payment_amount' => '149.90']),
            ]),
        ]);

        $paid = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->callbackPayload(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($paid->success);
        $this->assertSame(TransactionStatus::Paid, $paid->status);
        $this->assertStringContainsString('/odeme/durum-sorgu', (string) $this->history[0]['request']->getUri());
    }

    public function testPayWithoutCardReturnsPendingIframe(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'token' => 'iframe-token']),
            ]),
        ]);

        $pending = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($pending->success);
        $this->assertSame(TransactionStatus::Pending, $pending->status);
    }

    public function testNonSecureRequiresAllowFlag(): void
    {
        $gateway = new PayTrGateway($this->config());
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4355084355084358', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));
    }

    public function testNonSecureSalePostsSyncMode(): void
    {
        $gateway = new PayTrGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'merchant_oid' => 'SIP-10045']),
            ]),
        ]);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4355084355084358', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($paid->success);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('non_3d=1', $body);
        $this->assertStringContainsString('sync_mode=1', $body);
        $this->assertStringContainsString('payment_amount=149.90', $body);
    }

    public function testQueryAndRefund(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'payment_amount' => '149.90']),
                $this->json(['status' => 'success', 'merchant_oid' => 'SIP-10045', 'return_amount' => '149.90']),
                $this->json(['status' => 'success', 'merchant_oid' => 'SIP-10045', 'return_amount' => '10.00']),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(orderId: 'SIP-10045', amount: 14990));
        $this->assertTrue($query->success);
        $this->assertSame(14990, $query->transactions[0]['amount']);

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP-10045', amount: 14990, orderId: 'SIP-10045'));
        $this->assertTrue($refund->success);
        $this->assertSame(TransactionStatus::Refunded, $refund->status);

        $partial = $gateway->partialRefund(new PartialRefundRequest(referenceTransactionId: 'SIP-10045', amount: 1000, orderId: 'SIP-10045'));
        $this->assertTrue($partial->success);
        $this->assertStringContainsString('return_amount=10.00', (string) $this->history[2]['request']->getBody());
    }

    public function testNonSecureWaitCallbackIsPending(): void
    {
        $gateway = new PayTrGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'wait_callback', 'merchant_oid' => 'SIP-10045']),
            ]),
        ]);

        $pending = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4355084355084358', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($pending->success);
        $this->assertSame(TransactionStatus::Pending, $pending->status);
    }

    public function testCreateEftPaymentFormUsesEftIframe(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'token' => 'eft-token']),
            ]),
        ]);

        $form = $gateway->createEftPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            customerEmail: 'buyer@example.com',
        ));

        $this->assertSame('https://www.paytr.com/odeme/api/eft-token', $form->action);
        parse_str((string) $this->history[0]['request']->getBody(), $fields);
        $this->assertSame('eft', $fields['payment_type']);
        $expected = (new PayTrHash())->eftToken(
            '100',
            '127.0.0.1',
            'SIP-10045',
            'buyer@example.com',
            '14990',
            'eft',
            '1',
            'merchant-salt',
            'merchant-key',
        );
        $this->assertSame($expected, $fields['paytr_token']);
    }

    public function testQueryBinAndInstallments(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'brand' => 'bonus', 'cardType' => 'credit']),
                $this->json(['status' => 'success', 'brand' => 'bonus']),
                $this->json([
                    'status' => 'success',
                    'request_id' => 'req-1',
                    'oranlar' => ['bonus' => ['taksit_3' => '4.50']],
                ]),
            ]),
        ]);

        $bin = $gateway->queryBin('43550843');
        $this->assertSame('bonus', $bin['brand']);

        $installments = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 10000,
            card: new Card('4355084355084358', '12', '2030', '000', 'Test User'),
            installment: 3,
            transactionId: 'req-1',
        ));
        $this->assertTrue($installments->success);
        $this->assertSame(10450, $installments->vftAmount);
    }

    public function testListAndDeleteCards(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    ['ctoken' => 'card-1', 'last_4' => '4358', 'month' => '12', 'year' => '30', 'c_name' => 'Test User'],
                ]),
                $this->json(['status' => 'success']),
            ]),
        ]);

        $list = $gateway->listCards(new ListCardsRequest('user-token'));
        $this->assertTrue($list->success);
        $this->assertSame('card-1', $list->cards[0]->panCode);
        parse_str((string) $this->history[0]['request']->getBody(), $fields);
        $this->assertSame((new PayTrHash())->token('user-token', 'merchant-salt', 'merchant-key'), $fields['paytr_token']);

        $deleted = $gateway->deleteCard(new DeleteCardRequest('user-token', 'card-1'));
        $this->assertTrue($deleted->success);
    }

    public function testLinkCreateAndHistory(): void
    {
        $client = PaymentClient::paytr($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'id' => 'L1', 'link' => 'https://www.paytr.com/link/L1']),
                $this->json(['status' => 'success', 'id' => 'L1']),
                $this->json(['status' => 'success']),
                $this->json(['status' => 'success', 'list' => []]),
            ]),
        ]);

        $link = $client->createLink([
            'name' => 'Ornek Urun',
            'price' => 14990,
            'currency' => 'TRY',
            'max_installment' => '12',
            'link_type' => 'product',
            'lang' => 'tr',
        ]);
        $this->assertSame('L1', $link['id']);
        $this->assertSame('L1', $client->deleteLink('L1')['id'] ?? 'L1');
        $this->assertSame('success', $client->sendLinkSms('L1', '05551234567')['status']);
        $this->assertSame('success', $client->transactionHistory('2021-11-01 00:00:00', '2021-11-03 00:00:00')['status']);
    }

    public function testQueryDetailedMapsReturns(): void
    {
        $gateway = new PayTrGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'status' => 'success',
                    'payment_amount' => '149.90',
                    'net_tutar' => '139.90',
                    'returns' => [
                        ['return_amount' => '10.00', 'date_returned' => '2021-11-02 10:00:00'],
                    ],
                ]),
            ]),
        ]);

        $detail = $gateway->queryDetailed(new QueryDetailedRequest('SIP-10045'));
        $this->assertTrue($detail->success);
        $this->assertSame(14990, $detail->transactionAmount);
        $this->assertSame(1000, $detail->refundTransactionAmount);
        $this->assertSame(13990, $detail->netTransactionAmount);
    }

    public function testCreateBkmFormPostsBex(): void
    {
        $gateway = new PayTrGateway($this->config());
        $form = $gateway->createBkmForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            customerEmail: 'buyer@example.com',
        ));

        $this->assertSame('bex', $form->fields['payment_type']);
        $this->assertSame('149.90', $form->fields['payment_amount']);
        $expected = (new PayTrHash())->bkmToken(
            '100',
            '127.0.0.1',
            'SIP-10045',
            'buyer@example.com',
            '149.90',
            'bex',
            '0',
            '1',
            '',
            'merchant-salt',
            'merchant-key',
        );
        $this->assertSame($expected, $form->fields['paytr_token']);
    }

    public function testStoredCardFormOmitsPan(): void
    {
        $gateway = new PayTrGateway($this->config());
        $form = $gateway->createStoredCardThreeDForm(
            new PaymentFormRequest(
                amount: 14990,
                order: new Order('SIP-10045'),
                successUrl: 'https://www.store.com/success',
                errorUrl: 'https://www.store.com/fail',
                customerEmail: 'buyer@example.com',
            ),
            'user-token',
            'card-1',
            '000',
        );

        $this->assertSame('user-token', $form->fields['utoken']);
        $this->assertSame('card-1', $form->fields['ctoken']);
        $this->assertArrayNotHasKey('card_number', $form->fields);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '100',
            'merchant_key' => 'merchant-key',
            'merchant_salt' => 'merchant-salt',
            'test_mode' => true,
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
            'email' => 'buyer@example.com',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function callbackPayload(): array
    {
        $hash = (new PayTrHash())->callback('SIP-10045', 'success', '14990', 'merchant-salt', 'merchant-key');

        return [
            'merchant_oid' => 'SIP-10045',
            'status' => 'success',
            'total_amount' => '14990',
            'hash' => $hash,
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
    private function endpointsOf(PayTrGateway $gateway): array
    {
        $property = new \ReflectionProperty(PayTrGateway::class, 'endpoints');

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
