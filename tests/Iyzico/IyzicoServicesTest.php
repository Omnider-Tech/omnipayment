<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Iyzico;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\IyzicoHash;
use PHPUnit\Framework\TestCase;

final class IyzicoServicesTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testNonSecurePayRequiresAllowFlag(): void
    {
        $this->expectException(PaymentException::class);
        (new IyzicoGateway($this->config()))->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP-10045'),
        ));
    }

    public function testNonSecurePayPostsAuth(): void
    {
        $gateway = new IyzicoGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->paymentResponse()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: $this->card(),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('24478123', $response->transactionId);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/auth', (string) $this->history[0]['request']->getUri());
        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('5528790000000008', $body['paymentCard']['cardNumber'] ?? null);
        $this->assertArrayNotHasKey('secret_key', $body);
    }

    public function testTokenPayUsesStoredCard(): void
    {
        $gateway = new IyzicoGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->json($this->paymentResponse()),
            ]),
        ]);

        $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            panCode: 'card-token-1',
            customerNumber: 'card-user-1',
        ));

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('card-user-1', $body['paymentCard']['cardUserKey'] ?? null);
        $this->assertSame('card-token-1', $body['paymentCard']['cardToken'] ?? null);
    }

    public function testThreeDInitializeVerifyAndComplete(): void
    {
        $html = base64_encode('<html>3d</html>');
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'status' => 'success',
                    'paymentId' => '24478123',
                    'conversationId' => 'SIP-10045',
                    'threeDSHtmlContent' => $html,
                ]),
                $this->json($this->paymentResponse()),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: $this->card(),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));
        $this->assertTrue($form->enrolled);
        $this->assertStringContainsString('3d', $form->html);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/3dsecure/initialize', (string) $this->history[0]['request']->getUri());

        $callback = [
            'status' => 'success',
            'paymentId' => '24478123',
            'conversationData' => '',
            'conversationId' => 'SIP-10045',
            'mdStatus' => '1',
        ];
        $callback['signature'] = (new IyzicoHash())->responseSignature([
            $callback['conversationData'],
            $callback['conversationId'],
            $callback['mdStatus'],
            $callback['paymentId'],
            $callback['status'],
        ], 'test-secret-key');

        $verify = $gateway->verify(new VerifyRequest(
            payload: $callback,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
        $this->assertTrue($verify->success);
        $this->assertSame('24478123', $verify->mpiTransactionId);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            mpiTransactionId: $verify->mpiTransactionId,
        ));
        $this->assertTrue($paid->success);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/v2/3dsecure/auth', (string) $this->history[1]['request']->getUri());
    }

    public function testInstallmentBinAndCardStorage(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'status' => 'success',
                    'conversationId' => 'SIP-10045',
                    'installmentDetails' => [[
                        'installmentPrices' => [
                            ['installmentNumber' => 3, 'totalPrice' => 160.00],
                        ],
                    ]],
                ]),
                $this->json(['status' => 'success', 'binNumber' => '552879', 'cardType' => 'CREDIT_CARD']),
                $this->json(['status' => 'success', 'cardUserKey' => 'user-1', 'cardToken' => 'token-1']),
                $this->json([
                    'status' => 'success',
                    'cardDetails' => [[
                        'cardToken' => 'token-1',
                        'binNumber' => '552879',
                        'lastFourDigits' => '0008',
                        'cardAlias' => 'John Doe',
                    ]],
                ]),
                $this->json(['status' => 'success']),
            ]),
        ]);

        $installments = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 14990,
            card: $this->card(),
            installment: 3,
            order: new Order('SIP-10045'),
        ));
        $this->assertTrue($installments->success);
        $this->assertSame(16000, $installments->vftAmount);

        $bin = $gateway->queryBin('55287900');
        $this->assertSame('CREDIT_CARD', $bin['cardType'] ?? null);

        $token = $gateway->tokenize(new TokenizeRequest('user-1', $this->card()));
        $this->assertSame('token-1', $token->panCode);
        $this->assertSame('https://sandbox-api.iyzipay.com/cardstorage/card', (string) $this->history[2]['request']->getUri());

        $list = $gateway->listCards(new ListCardsRequest('user-1'));
        $this->assertCount(1, $list->cards);
        $this->assertSame('token-1', $list->cards[0]->panCode);

        $deleted = $gateway->deleteCard(new DeleteCardRequest('user-1', 'token-1'));
        $this->assertTrue($deleted->success);
        $this->assertSame('DELETE', $this->history[4]['request']->getMethod());
    }

    public function testItemRefundAndPayWithIyzico(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'paymentId' => '24478123', 'conversationId' => '26509581']),
                $this->json($this->initializeResponse()),
            ]),
        ]);

        $refund = $gateway->refund(new RefundRequest(
            referenceTransactionId: '24478123',
            amount: 1000,
            transactionId: '26509581',
        ));
        $this->assertTrue($refund->success);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/refund', (string) $this->history[0]['request']->getUri());

        $form = $gateway->createPayWithIyzicoForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
        $this->assertSame('token-1', $form->fields['token']);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/pay-with-iyzico/initialize', (string) $this->history[1]['request']->getUri());
    }

    public function testLinkReportingSubscriptionHealthAndPayPos(): void
    {
        $client = PaymentClient::iyzico($this->config([
            'paypos_secret_key' => 'paypos-secret',
        ]), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success', 'token' => 'LINK1']),
                $this->json(['status' => 'success', 'transactions' => []]),
                $this->json(['status' => 'success', 'data' => ['referenceCode' => 'sub-1']]),
                $this->json(['status' => 'success']),
                $this->json(['session_key' => 'sess-1']),
            ]),
        ]);

        $link = $client->createLink([
            'name' => 'test',
            'description' => 'description',
            'price' => 80.0,
            'currencyCode' => 'TRY',
            'encodedImageFile' => 'abc',
        ]);
        $this->assertSame('LINK1', $link['token'] ?? null);
        $this->assertSame('POST', $this->history[0]['request']->getMethod());

        $report = $client->reportingTransactions('2025-12-16');
        $this->assertSame('success', $report['status'] ?? null);
        $this->assertSame('GET', $this->history[1]['request']->getMethod());
        $this->assertStringContainsString('/v2/reporting/payment/transactions', (string) $this->history[1]['request']->getUri());

        $subscription = $client->subscriptionRequest('POST', '/v2/subscription/products?locale=tr', [
            'name' => 'productName',
            'description' => 'description',
        ]);
        $this->assertSame('sub-1', $subscription['data']['referenceCode'] ?? null);

        $health = $client->healthCheck();
        $this->assertSame('success', $health['status'] ?? null);
        $this->assertSame('', $this->history[3]['request']->getHeaderLine('Authorization'));

        $paypos = $client->payPos('get_auth_key', [
            'agent_id' => '1001',
            'user_id' => 'osmano',
        ]);
        $this->assertSame('sess-1', $paypos['session_key'] ?? null);
        $this->assertSame('https://api.paynet.com.tr/v1/agent/get_auth_key', (string) $this->history[4]['request']->getUri());
        $this->assertSame('Basic paypos-secret', $this->history[4]['request']->getHeaderLine('Authorization'));
    }

    public function testMarketplaceApproveUsesItemEndpoint(): void
    {
        $gateway = new IyzicoGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['status' => 'success']),
            ]),
        ]);

        $raw = $gateway->approveItem('26476059');
        $this->assertSame('success', $raw['status'] ?? null);
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/iyzipos/item/approve', (string) $this->history[0]['request']->getUri());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'api_key' => 'sandbox-api-key',
            'secret_key' => 'test-secret-key',
            'test_mode' => true,
            'buyer' => [
                'id' => 'BY789',
                'name' => 'John',
                'surname' => 'Doe',
                'identityNumber' => '74300864791',
                'email' => 'buyer@example.com',
                'gsmNumber' => '+905350000000',
                'registrationAddress' => 'Istanbul',
                'city' => 'Istanbul',
                'country' => 'Turkey',
            ],
        ];
    }

    private function card(): Card
    {
        return new Card('5528790000000008', '12', '2030', '123', 'John Doe');
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentResponse(): array
    {
        return [
            'status' => 'success',
            'conversationId' => 'SIP-10045',
            'price' => 149.90,
            'paidPrice' => 149.90,
            'paymentId' => '24478123',
            'fraudStatus' => 1,
            'basketId' => 'SIP-10045',
            'currency' => 'TRY',
            'authCode' => '930115',
            'phase' => 'AUTH',
            'paymentStatus' => 'SUCCESS',
            'installment' => 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function initializeResponse(): array
    {
        $payload = [
            'status' => 'success',
            'conversationId' => 'SIP-10045',
            'token' => 'token-1',
            'checkoutFormContent' => '<script type="text/javascript">var iyziInit = {};</script>',
            'paymentPageUrl' => 'https://sandbox-api.iyzipay.com/checkoutform/token-1',
        ];
        $payload['signature'] = (new IyzicoHash())->responseSignature(
            [$payload['conversationId'], $payload['token']],
            'test-secret-key',
        );

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function json(array $payload): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR));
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
