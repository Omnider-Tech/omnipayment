<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Paratika;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Paratika\ParatikaGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\ParatikaHash;
use PHPUnit\Framework\TestCase;

final class ParatikaGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new ParatikaGateway(['merchant' => '10000000']);
    }

    public function testTestModeSelectsParatikaEndpoints(): void
    {
        $gateway = new ParatikaGateway($this->config());
        $this->assertSame('paratika', $gateway->name());
        $this->assertSame('https://entegrasyon.paratika.com.tr/paratika/api/v2', $this->prop($gateway, 'endpoints')['api']);
    }

    public function testPaymentClientFactoryUsesParatika(): void
    {
        $this->assertSame('paratika', PaymentClient::make('paratika', $this->config())->gateway()->name());
        $this->assertSame('paratika', PaymentClient::paratika($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormOpensHostedPage(): void
    {
        $gateway = new ParatikaGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->json(['responseCode' => '00', 'sessionToken' => 'TOKEN1'])]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://entegrasyon.paratika.com.tr/payment/TOKEN1', $form->action);
        $this->assertStringContainsString('ACTION=SESSIONTOKEN', urldecode((string) $this->history[0]['request']->getBody()));
        $this->assertStringContainsString('AMOUNT=149.90', urldecode((string) $this->history[0]['request']->getBody()));
    }

    public function testCreateThreeDFormUsesAuth3dByDefault(): void
    {
        $gateway = new ParatikaGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->json(['responseCode' => '00', 'sessionToken' => 'TOKEN1'])]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));

        $this->assertSame('https://entegrasyon.paratika.com.tr/paratika/api/v2/post/auth3d/TOKEN1', $form->acsUrl);
        $this->assertSame('5406675406675403', $form->fields['pan']);
        $this->assertSame('[redacted]', $form->raw['fields']['pan'] ?? null);
    }

    public function testCreateThreeDFormUsesSale3dWhenConfigured(): void
    {
        $gateway = new ParatikaGateway($this->config(['payment_model' => '3dpay']), [
            'guzzle' => $this->guzzle([$this->json(['responseCode' => '00', 'sessionToken' => 'TOKEN1'])]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));

        $this->assertSame('https://entegrasyon.paratika.com.tr/paratika/api/v2/post/sale3d/TOKEN1', $form->acsUrl);
    }

    public function testNonSecurePaySendsSale(): void
    {
        $gateway = new ParatikaGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([$this->json($this->approved())]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertStringContainsString('ACTION=SALE', urldecode((string) $this->history[0]['request']->getBody()));
        $this->assertStringContainsString('CARDEXPIRY=12.2030', urldecode((string) $this->history[0]['request']->getBody()));
    }

    public function testVerifyClassicThreeDSalesThenQueries(): void
    {
        $gateway = new ParatikaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->approved()),
                $this->json($this->queryBody()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: $this->signedCallback(['auth3DToken' => 'AUTH1', 'mdStatus' => '1', 'sessionToken' => 'TOKEN1']),
            verifyEnrollmentRequestId: 'SIP10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertStringContainsString('AUTH3DTOKEN=AUTH1', urldecode((string) $this->history[0]['request']->getBody()));
        $this->assertStringContainsString('ACTION=QUERYTRANSACTION', urldecode((string) $this->history[1]['request']->getBody()));
    }

    public function testQueryCancelRefundCaptureBinAndInstallment(): void
    {
        $gateway = new ParatikaGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->queryBody()),
                $this->json($this->approved()),
                $this->json($this->queryBody()),
                $this->json($this->approved()),
                $this->json($this->approved()),
                $this->json(['responseCode' => '00', 'bin' => ['bin' => '540667', 'cardBrand' => 'MASTERCARD']]),
                $this->json([
                    'responseCode' => '00',
                    'paymentSystemList' => [['installmentList' => [['count' => '3']]]],
                ]),
                $this->json($this->queryBody('PREAUTH')),
            ]),
        ]);

        $this->assertTrue($gateway->query(new QueryRequest(orderId: 'SIP10045', amount: 14990))->success);
        $this->assertSame(TransactionStatus::Cancelled, $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Refunded, $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Captured, $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP10045', amount: 14990))->status);
        $this->assertSame('540667', $gateway->queryBin('5406675406675403')['bin']['bin'] ?? null);
        $this->assertTrue($gateway->queryInstallments(new InstallmentQueryRequest(14990, $this->card(), 3))->success);
        $this->assertTrue($gateway->queryDetailed(new QueryDetailedRequest('SIP10045'))->success);
    }

    public function testPayWithoutCardReturnsHostedForm(): void
    {
        $gateway = new ParatikaGateway($this->config([
            'success_url' => 'https://www.store.com/success',
        ]), [
            'guzzle' => $this->guzzle([$this->json(['responseCode' => '00', 'sessionToken' => 'TOKEN1'])]),
        ]);

        $response = $gateway->pay(new PaymentRequest(amount: 14990, order: new Order('SIP10045')));
        $this->assertSame(TransactionStatus::Pending, $response->status);
    }

    public function testPreAuthNonSecureSendsPreauth(): void
    {
        $gateway = new ParatikaGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([$this->json($this->approved())]),
        ]);

        $response = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertSame(TransactionStatus::Authorized, $response->status);
        $this->assertStringContainsString('ACTION=PREAUTH', urldecode((string) $this->history[0]['request']->getBody()));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant' => '10000000',
            'merchant_user' => 'api@merchant.test',
            'merchant_password' => 'secret',
            'secret_key' => 'hash-secret',
            'test_mode' => true,
        ];
    }

    private function card(): Card
    {
        return new Card('5406675406675403', '12', '2030', '000', 'TEST USER');
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function signedCallback(array $extra = []): array
    {
        $payload = $extra + [
            'merchantPaymentId' => 'SIP10045',
            'customerId' => 'SIP10045',
            'sessionToken' => 'TOKEN1',
            'responseCode' => '00',
            'random' => 'rnd',
        ];
        $payload['sdSha512'] = (new ParatikaHash())->callback(
            $payload['merchantPaymentId'],
            $payload['customerId'],
            $payload['sessionToken'],
            $payload['responseCode'],
            $payload['random'],
            'hash-secret',
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function approved(): array
    {
        return [
            'responseCode' => '00',
            'responseMsg' => 'Approved',
            'pgTranId' => 'PG1',
            'pgTranApprCode' => '123456',
            'pgTranRefId' => 'REF1',
            'merchantPaymentId' => 'SIP10045',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queryBody(string $type = 'SALE'): array
    {
        return [
            'responseCode' => '00',
            'responseMsg' => 'Approved',
            'transactionList' => [[
                'pgTranId' => 'PG1',
                'pgTranApprCode' => '123456',
                'pgTranRefId' => 'REF1',
                'amount' => 149.90,
                'transactionStatus' => 'AP',
                'transactionType' => $type,
                'merchantPaymentId' => 'SIP10045',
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

    private function prop(object $object, string $name): mixed
    {
        $property = new \ReflectionProperty($object, $name);

        return $property->getValue($object);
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
