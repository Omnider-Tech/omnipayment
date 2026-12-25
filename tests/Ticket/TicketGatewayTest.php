<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Ticket;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Ticket\TicketGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\TicketHash;
use PHPUnit\Framework\TestCase;

final class TicketGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new TicketGateway(['merchant_no' => 'merchant']);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new TicketGateway($this->config() + [
            'api_base_url' => 'http://virtualpos-api.edenred.com.tr',
        ]);
    }

    public function testDefaultEndpointIsEdenredApi(): void
    {
        $gateway = new TicketGateway($this->config());
        $this->assertSame('ticket', $gateway->name());
        $this->assertSame('https://virtualpos-api.edenred.com.tr', $this->apiBaseOf($gateway));
    }

    public function testPaymentClientFactoryUsesTicket(): void
    {
        $this->assertSame('ticket', PaymentClient::make('ticket', $this->config())->gateway()->name());
        $this->assertSame('ticket', PaymentClient::ticket($this->config())->gateway()->name());
    }

    public function testStartHashUsesIso88599Sha256Hex(): void
    {
        $raw = 'merchantterminalşifre12345671234567100012345key';
        $expected = hash('sha256', mb_convert_encoding($raw, 'ISO-8859-9', 'UTF-8'));
        $this->assertSame($expected, (new TicketHash())->generate($raw));
        $this->assertNotSame(
            hash('sha256', mb_convert_encoding('merchantterminalşifre12345671234567123456100012345key', 'ISO-8859-9', 'UTF-8')),
            $expected,
        );
    }

    public function testCreatePaymentFormStartsSaleAndReturnsRedirect(): void
    {
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Success' => true,
                    'Id' => 'sale-1',
                    'VposSalesUrl' => 'https://virtualpos.edenred.com.tr/pay',
                ]),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 12345,
            order: new Order('1234567'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));

        $this->assertSame('https://virtualpos.edenred.com.tr/pay', $form->action);
        $this->assertSame('sale-1', $form->fields['Id']);
        $this->assertSame('1234567', $form->orderId);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(1234567, $payload['ReferenceId']);
        $this->assertSame(1234567, $payload['SalesReferenceId']);
        $this->assertSame(1000, $payload['ServiceId']);
        $this->assertSame(12345, $payload['TransactionAmount']);
        $this->assertSame('', $payload['UserAccountId']);
        $this->assertSame(
            (new TicketHash())->generate('merchantterminalşifre12345671234567100012345key'),
            $payload['Hash'],
        );
        $this->assertStringContainsString('/api/Sales/Start', (string) $this->history[0]['request']->getUri());
    }

    public function testPayReturnsPendingRedirect(): void
    {
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Success' => true,
                    'Id' => 'sale-1',
                    'VposSalesUrl' => 'https://virtualpos.edenred.com.tr/pay',
                ]),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 12345,
            order: new Order('1234567'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('sale-1', $response->transactionId);
        $this->assertSame('1234567', $response->orderId);
    }

    public function testStartRejectsNonEdenredSalesUrl(): void
    {
        $this->expectException(PaymentException::class);
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Success' => true,
                    'Id' => 'sale-1',
                    'VposSalesUrl' => 'https://evil.example/pay',
                ]),
            ]),
        ]);
        $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 12345,
            order: new Order('1234567'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));
    }

    public function testStartRequiresNumericReference(): void
    {
        $this->expectException(PaymentException::class);
        (new TicketGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 12345,
            order: new Order('INV-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));
    }

    public function testInquiryApprovesPaidSale(): void
    {
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Status' => 1,
                    'Id' => 'sale-1',
                    'ReferenceId' => 1234567,
                    'SalesReferenceId' => 1234567,
                    'TransactionAmount' => 12345,
                ]),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            transactionId: 'sale-1',
            orderId: '1234567',
            amount: 12345,
        ));

        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $this->assertStringContainsString('/api/Sales/Inquiry', (string) $this->history[0]['request']->getUri());
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('sale-1', $payload['Id']);
        $this->assertSame(1234567, $payload['ReferenceId']);
    }

    public function testInquiryRejectsAmountMismatch(): void
    {
        $this->expectException(QueryException::class);
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Status' => 1,
                    'TransactionAmount' => 12344,
                ]),
            ]),
        ]);
        $gateway->query(new QueryRequest(
            transactionId: 'sale-1',
            orderId: '1234567',
            amount: 12345,
        ));
    }

    public function testInquiryDeclinedStatusIsFailed(): void
    {
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json(['Status' => 0]),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            transactionId: 'sale-1',
            orderId: '1234567',
            amount: 12345,
        ));

        $this->assertFalse($query->success);
        $this->assertSame('failed', $query->status);
    }

    public function testVerifyPaymentFormUsesSavedStartId(): void
    {
        $gateway = new TicketGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->json([
                    'Status' => 1,
                    'Id' => 'sale-1',
                    'ReferenceId' => '1234567',
                    'TransactionAmount' => '12345',
                ]),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['Id' => 'different'],
            orderId: '1234567',
            amount: 12345,
            requestId: 'sale-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $payload = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('sale-1', $payload['Id']);
    }

    public function testVerifyPaymentFormRequiresStartId(): void
    {
        $this->expectException(VerificationException::class);
        (new TicketGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: ['Id' => 'different'],
            orderId: '1234567',
            amount: 12345,
        ));
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_no' => 'merchant',
            'terminal_no' => 'terminal',
            'password' => 'şifre',
            'hash_key' => 'key',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function apiBaseOf(TicketGateway $gateway): string
    {
        $property = new \ReflectionProperty(TicketGateway::class, 'apiBase');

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
