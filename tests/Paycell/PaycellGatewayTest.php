<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Paycell;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Paycell\PaycellGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\TestCase;

final class PaycellGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new PaycellGateway(['merchant_code' => '9998']);
    }

    public function testTestModeSelectsPaycellEndpoints(): void
    {
        $endpoints = $this->prop(new PaycellGateway($this->config()), 'endpoints');
        $this->assertSame('https://omccstb.turkcell.com.tr/paymentmanagement/rest', $endpoints['token']);
        $this->assertSame('https://tpay-test.turkcell.com.tr/tpay/provision/services/restful/getCardToken', $endpoints['api']);
        $this->assertSame('https://omccstb.turkcell.com.tr/paymentmanagement/rest/threeDSecure', $endpoints['three_d']);
    }

    public function testPaymentClientFactoryUsesPaycell(): void
    {
        $this->assertSame('paycell', PaymentClient::make('paycell', $this->config())->gateway()->name());
        $this->assertSame('paycell', PaymentClient::paycell($this->config())->gateway()->name());
    }

    public function testTokenizeReturnsCardToken(): void
    {
        $gateway = new PaycellGateway($this->config(), [
            'guzzle' => $this->guzzle([$this->json($this->tokenOk())]),
        ]);

        $response = $gateway->tokenize(new TokenizeRequest('905551112233', $this->card()));
        $this->assertTrue($response->success);
        $this->assertSame('CARDTOKEN1', $response->panCode);
        $this->assertStringContainsString('/getCardTokenSecure', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('"hashData"', (string) $this->history[0]['request']->getBody());
        $this->assertArrayNotHasKey('creditCardNo', $response->raw);
    }

    public function testCreateThreeDFormBuildsPaycellForm(): void
    {
        $gateway = new PaycellGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenOk()),
                $this->json($this->sessionOk()),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP10045'),
        ));

        $this->assertSame('https://omccstb.turkcell.com.tr/paymentmanagement/rest/threeDSecure', $form->acsUrl);
        $this->assertSame('SESSION1', $form->fields['threeDSessionId']);
        $this->assertSame('CARDTOKEN1', $form->md);
        $this->assertSame('SESSION1', $form->verifyEnrollmentRequestId);
    }

    public function testNonSecurePayProvisionsAfterToken(): void
    {
        $gateway = new PaycellGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenOk()),
                $this->json($this->provisionOk()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertStringContainsString('/provisionAll/', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('"amount":"14990"', (string) $this->history[1]['request']->getBody());
    }

    public function testVerifyCompletesThreeDThenQueries(): void
    {
        $gateway = new PaycellGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->threeDOk()),
                $this->json($this->provisionOk()),
                $this->json($this->inquiryOk()),
            ]),
        ]);

        $response = $gateway->verify(new VerifyRequest(
            payload: [
                'orderId' => 'SIP10045',
                'cardToken' => 'CARDTOKEN1',
                'threeDSessionId' => 'SESSION1',
            ],
            verifyEnrollmentRequestId: 'SESSION1',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('paid', $response->status);
        $this->assertStringContainsString('/getThreeDSessionResult/', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('/provisionAll/', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('/inquireAll/', (string) $this->history[2]['request']->getUri());
    }

    public function testQueryCancelRefundAndCapture(): void
    {
        $gateway = new PaycellGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json($this->inquiryOk()),
                $this->json($this->inquiryOk()),
                $this->json($this->provisionOk()),
                $this->json($this->inquiryOk()),
                $this->json($this->provisionOk()),
                $this->json($this->provisionOk()),
            ]),
        ]);

        $this->assertTrue($gateway->query(new QueryRequest(orderId: 'SIP10045', amount: 14990))->success);
        $this->assertSame(TransactionStatus::Cancelled, $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Refunded, $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP10045'))->status);
        $this->assertSame(TransactionStatus::Captured, $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP10045', amount: 14990))->status);
        $this->assertStringContainsString('/reverse/', (string) $this->history[2]['request']->getUri());
        $this->assertStringContainsString('/refundAll/', (string) $this->history[4]['request']->getUri());
        $this->assertStringContainsString('/provisionAll/', (string) $this->history[5]['request']->getUri());
    }

    public function testPreAuthNonSecureUsesPreauthType(): void
    {
        $gateway = new PaycellGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->tokenOk()),
                $this->json($this->provisionOk()),
            ]),
        ]);

        $response = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));

        $this->assertSame(TransactionStatus::Authorized, $response->status);
        $this->assertStringContainsString('"paymentType":"PREAUTH"', (string) $this->history[1]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'application_name' => 'PAYCELLTEST',
            'application_pwd' => 'PaycellTestPassword',
            'secure_code' => 'PAYCELL12345',
            'merchant_code' => '9998',
            'msisdn' => '5551112233',
            'test_mode' => true,
        ];
    }

    private function card(): Card
    {
        return new Card('5578293000121055', '11', '40', '238', 'TEST USER');
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenOk(): array
    {
        return [
            'header' => ['responseCode' => '0', 'responseDescription' => 'OK'],
            'cardToken' => 'CARDTOKEN1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionOk(): array
    {
        return [
            'responseHeader' => ['responseCode' => '0', 'responseDescription' => 'OK'],
            'threeDSessionId' => 'SESSION1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function threeDOk(): array
    {
        return [
            'responseHeader' => ['responseCode' => '0', 'responseDescription' => 'OK'],
            'mdStatus' => '1',
            'threeDOperationResult' => ['threeDResult' => '0', 'threeDResultDescription' => 'OK'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function provisionOk(): array
    {
        return [
            'responseHeader' => ['responseCode' => '0', 'responseDescription' => 'OK'],
            'orderId' => 'ORD1',
            'approvalCode' => '123456',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inquiryOk(string $type = 'SALE'): array
    {
        return [
            'responseHeader' => ['responseCode' => '0', 'responseDescription' => 'OK'],
            'status' => 'SUCCESS',
            'orderId' => 'ORD1',
            'provisionList' => [[
                'provisionType' => $type,
                'amount' => '14990',
                'approvalCode' => '123456',
                'responseCode' => '0',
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
