<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsWebhookAcknowledgement;
use OmniPayment\Contracts\SupportsWebhookVerification;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentClientTest extends TestCase
{
    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function gatewayIdProvider(): array
    {
        /** @var array<string, class-string> $gateways */
        $gateways = require dirname(__DIR__) . '/src/Config/gateways.php';
        $rows = [];
        foreach (array_keys($gateways) as $id) {
            $expected = match ($id) {
                'finansbank_nestpay' => 'qnb_nestpay',
                'finansbank_payfor' => 'qnb_payfor',
                default => $id,
            };
            $rows[] = [$id, $expected];
        }

        return $rows;
    }

    #[DataProvider('gatewayIdProvider')]
    public function testMakeCreatesEveryRegisteredGateway(string $id, string $expectedName): void
    {
        $client = PaymentClient::make($id, $this->configFor($id));

        $this->assertInstanceOf(PaymentGatewayInterface::class, $client->gateway());
        $this->assertSame($expectedName, $client->gateway()->name());
    }

    public function testAliasesResolveToCanonicalFactories(): void
    {
        $nestpay = $this->configFor('qnb_nestpay');
        $payfor = $this->configFor('qnb_payfor');

        $this->assertSame('qnb_nestpay', PaymentClient::make('finansbank_nestpay', $nestpay)->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::finansbankNestpay($nestpay)->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::qnbNestpay($nestpay)->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::make('finansbank_payfor', $payfor)->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::finansbankPayfor($payfor)->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::qnbPayfor($payfor)->gateway()->name());
    }

    public function testMakeRejectsUnknownGateway(): void
    {
        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Unknown gateway [not-a-bank].');
        PaymentClient::make('not-a-bank', []);
    }

    public function testMakeRejectsMissingMerchantCredentials(): void
    {
        $this->expectException(GatewayException::class);
        PaymentClient::make('vakifbank', ['test_mode' => true]);
    }

    public function testTicketDoesNotSupportRefundCancelCaptureOrPreAuth(): void
    {
        $client = PaymentClient::ticket($this->configFor('ticket'));

        $this->assertInstanceOf(SupportsPaymentForm::class, $client->gateway());
        $this->assertInstanceOf(SupportsQuery::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsRefund::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsCancel::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsCapture::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsPreAuth::class, $client->gateway());

        try {
            $client->refund(new RefundRequest(referenceTransactionId: 'tx-1', amount: 100));
            $this->fail('Ticket refund must be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('does not support', $e->getMessage());
        }

        try {
            $client->cancel(new CancelRequest(referenceTransactionId: 'tx-1'));
            $this->fail('Ticket cancel must be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('does not support', $e->getMessage());
        }

        try {
            $client->capture(new CaptureRequest(referenceTransactionId: 'tx-1', amount: 100));
            $this->fail('Ticket capture must be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('does not support', $e->getMessage());
        }

        $this->expectException(GatewayException::class);
        $client->preAuth(new PreAuthRequest(amount: 100, order: new Order('SIP-1')));
    }

    public function testAkbankDoesNotSupportCaptureOrPreAuth(): void
    {
        $client = PaymentClient::akbank($this->configFor('akbank'));

        $this->assertInstanceOf(SupportsRefund::class, $client->gateway());
        $this->assertInstanceOf(SupportsCancel::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsCapture::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsPreAuth::class, $client->gateway());

        $this->expectException(GatewayException::class);
        $client->capture(new CaptureRequest(referenceTransactionId: 'SIP-1', amount: 14990));
    }

    public function testSetcardDoesNotSupportCancel(): void
    {
        $client = PaymentClient::setcard($this->configFor('setcard'));

        $this->assertInstanceOf(SupportsRefund::class, $client->gateway());
        $this->assertNotInstanceOf(SupportsCancel::class, $client->gateway());

        $this->expectException(GatewayException::class);
        $client->cancel(new CancelRequest(referenceTransactionId: 'tx-1'));
    }

    public function testWebhookCapabilitiesMatchImplementedGateways(): void
    {
        $iyzico = PaymentClient::iyzico($this->configFor('iyzico'));
        $paytr = PaymentClient::paytr($this->configFor('paytr'));
        $moka = PaymentClient::moka($this->configFor('moka'));
        $garanti = PaymentClient::garanti($this->configFor('garanti'));

        $this->assertInstanceOf(SupportsWebhookVerification::class, $iyzico->gateway());
        $this->assertNotInstanceOf(SupportsWebhookVerification::class, $paytr->gateway());
        $this->assertInstanceOf(SupportsWebhookAcknowledgement::class, $paytr->gateway());
        $this->assertInstanceOf(SupportsWebhookAcknowledgement::class, $moka->gateway());
        $this->assertNotInstanceOf(SupportsWebhookAcknowledgement::class, $garanti->gateway());

        $this->assertSame('OK', $paytr->webhookAcknowledgement(true));
        $this->assertNotSame('', $paytr->webhookAcknowledgementContentType());

        try {
            $garanti->verifyWebhook(['status' => 'SUCCESS']);
            $this->fail('Garanti webhook verification must be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('does not support', $e->getMessage());
        }
    }

    public function testPayDelegatesToGatewayWithoutHttpForHostedNestPay(): void
    {
        $client = PaymentClient::make('akbank_nestpay', $this->configFor('akbank_nestpay') + [
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
        ]);

        $response = $client->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('SIP-10045', $response->orderId);
    }

    public function testCreatePaymentFormDelegatesWhenCapabilityExists(): void
    {
        $client = PaymentClient::akbankNestpay($this->configFor('akbank_nestpay'));
        $form = $client->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        ));

        $this->assertSame('SIP-10045', $form->orderId);
        $this->assertSame(14990, $form->amount);
        $this->assertArrayHasKey('hash', $form->fields);
    }

    /**
     * @return array<string, mixed>
     */
    private function configFor(string $id): array
    {
        $nestpay = [
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
        $payfor = [
            'merchant_id' => '085300000009704',
            'user_code' => 'api-user',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
        $payflex = [
            'merchant_id' => '000100000013506',
            'password' => '123456',
            'terminal_no' => 'VP000579',
            'test_mode' => true,
        ];

        return match (true) {
            str_ends_with($id, '_nestpay') => $nestpay,
            str_ends_with($id, '_payfor') => $payfor,
            in_array($id, ['vakifbank', 'ziraat_payflex', 'isbank_payflex'], true) => $payflex,
            $id === 'setcard' => [
                'merchant_id' => '111111',
                'terminal_id' => '55555555',
                'store_key' => 'store-key',
                'test_mode' => true,
            ],
            $id === 'multinet' => [
                'merchant_id' => '123',
                'terminal_id' => '555555',
                'salt_key' => 'salt-key',
                'token' => 'user-token',
                'test_mode' => true,
            ],
            $id === 'tokenflex' => [
                'merchant_no' => 10001,
                'terminal_no' => 20002,
                'username' => 'oas-user',
                'password' => 'oas-pass',
                'ois_username' => 'ois-user',
                'ois_password' => 'ois-pass',
                'test_mode' => true,
            ],
            $id === 'metropol' => [
                'consumer_id' => '10001',
                'consumer_name' => 'demo-user',
                'ref_no' => '20002',
                'access_key' => 'demo-access-key',
                'salt_key' => '1234567890123456',
                'merchant_code' => '0000000001',
                'terminal_code' => '0000000002',
                'test_mode' => true,
            ],
            $id === 'pluxee' => [
                'username' => 'demo-user',
                'password' => 'demo-pass',
                'merchant_no' => '133938',
                'terminal_no' => '531098',
                'payment_key' => 'dummy-pluxee-public-key',
                'test_mode' => true,
            ],
            $id === 'ticket' => [
                'merchant_no' => 'merchant',
                'terminal_no' => 'terminal',
                'password' => 'dummy-password',
                'hash_key' => 'key',
                'success_url' => 'https://merchant.example/ok',
                'error_url' => 'https://merchant.example/fail',
                'test_mode' => true,
            ],
            $id === 'akbank' => [
                'merchant_safe_id' => str_repeat('A', 32),
                'terminal_safe_id' => str_repeat('B', 32),
                'secret_key' => 'test-secret',
                'test_mode' => true,
            ],
            $id === 'garanti' => [
                'merchant_id' => '7000679',
                'terminal_id' => '30691297',
                'password' => 'test-password',
                'store_key' => 'test-store-key',
                'test_mode' => true,
            ],
            $id === 'denizbank' => [
                'merchant_id' => '3123',
                'user_code' => 'api-user',
                'merchant_pass' => 'test-merchant-pass',
                'test_mode' => true,
            ],
            $id === 'yapikredi' => [
                'merchant_id' => '6706598320',
                'terminal_id' => '67005551',
                'posnet_id' => '9644',
                'enc_key' => '10,10,10,10,10,10,10,10',
                'test_mode' => true,
            ],
            $id === 'albaraka' => [
                'merchant_id' => '6700000001',
                'terminal_id' => '67000001',
                'posnet_id' => '1010000000000001',
                'enc_key' => '10,10,10,10,10,10,10,10',
                'test_mode' => true,
            ],
            $id === 'kuveyt' => [
                'merchant_id' => '496',
                'customer_id' => '400235',
                'username' => 'apitest',
                'password' => 'api123',
                'test_mode' => true,
            ],
            $id === 'vakif_katilim' => [
                'merchant_id' => '100',
                'customer_id' => '200',
                'username' => 'apiuser',
                'password' => 'api-pass',
                'test_mode' => true,
            ],
            $id === 'iyzico' => [
                'api_key' => 'sandbox-api-key',
                'secret_key' => 'test-secret-key',
                'test_mode' => true,
            ],
            $id === 'paytr' => [
                'merchant_id' => '100',
                'merchant_key' => 'merchant-key',
                'merchant_salt' => 'merchant-salt',
                'test_mode' => true,
                'success_url' => 'https://www.store.com/success',
                'error_url' => 'https://www.store.com/fail',
                'email' => 'buyer@example.com',
            ],
            $id === 'param' => [
                'merchant_id' => '10738',
                'username' => 'Test',
                'password' => 'Test',
                'guid' => 'GUID-SECRET',
                'terminal_id' => '10738',
                'test_mode' => true,
            ],
            $id === 'tosla' => [
                'merchant_id' => '1000000494',
                'username' => 'api-user',
                'password' => 'api-pass',
                'test_mode' => true,
            ],
            $id === 'sipay' => [
                'app_id' => 'app-id',
                'app_secret' => 'app-secret',
                'merchant_key' => 'merchant-key',
                'test_mode' => true,
            ],
            $id === 'moka' => [
                'dealer_code' => '250',
                'username' => 'testuser',
                'password' => 'secret',
                'test_mode' => true,
            ],
            $id === 'paratika' => [
                'merchant' => '10000000',
                'merchant_user' => 'api@merchant.test',
                'merchant_password' => 'secret',
                'secret_key' => 'hash-secret',
                'test_mode' => true,
            ],
            $id === 'paycell' => [
                'application_name' => 'PAYCELLTEST',
                'application_pwd' => 'PaycellTestPassword',
                'secure_code' => 'PAYCELL12345',
                'merchant_code' => '9998',
                'msisdn' => '5551112233',
                'test_mode' => true,
            ],
            default => throw new \InvalidArgumentException('No dummy config for ' . $id),
        };
    }
}
