<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Payment;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Akbank\AkbankGateway;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\Albaraka\AlbarakaGateway;
use OmniPayment\Gateways\Denizbank\DenizbankGateway;
use OmniPayment\Gateways\Garanti\GarantiGateway;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
use OmniPayment\Gateways\Kuveyt\KuveytGateway;
use OmniPayment\Gateways\Moka\MokaGateway;
use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Gateways\Param\ParamGateway;
use OmniPayment\Gateways\Paratika\ParatikaGateway;
use OmniPayment\Gateways\Paycell\PaycellGateway;
use OmniPayment\Gateways\PayTr\PayTrGateway;
use OmniPayment\Gateways\Pluxee\PluxeeGateway;
use OmniPayment\Gateways\QnbPayfor\QnbPayforGateway;
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Gateways\Sipay\SipayGateway;
use OmniPayment\Gateways\Ticket\TicketGateway;
use OmniPayment\Gateways\TokenFlex\TokenFlexGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway;
use OmniPayment\Gateways\Yapikredi\YapikrediGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Response\TransactionStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AmountValidationTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    /**
     * @return list<array{0: int}>
     */
    public static function nonPositiveAmountProvider(): array
    {
        return [
            [0],
            [-1],
            [-14990],
        ];
    }

    /**
     * @return list<array{0: int}>
     */
    public static function negativeAmountProvider(): array
    {
        return [
            [-1],
            [-14990],
        ];
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testNestPayPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('NestPay amount must be greater than 0.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPayForPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('PayFor amount must be greater than 0.');
        (new QnbPayforGateway($this->payforConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testAkbankPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Akbank amount must be greater than 0.');
        (new AkbankGateway($this->akbankConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testGarantiPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Garanti amount must be greater than 0.');
        (new GarantiGateway($this->garantiConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testDenizbankPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('DenizBank amount must be greater than 0.');
        (new DenizbankGateway($this->denizbankConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testIyzicoPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('iyzico amount must be greater than 0.');
        (new IyzicoGateway($this->iyzicoConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPosNetFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('PosNet amount must be greater than 0.');
        (new YapikrediGateway($this->posnetConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPosNetV1FormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('PosNet V1 amount must be greater than 0.');
        (new AlbarakaGateway($this->posnetV1Config()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testKuveytThreeDFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Kuveyt amount must be greater than 0.');
        (new KuveytGateway($this->kuveytConfig()))->createThreeDForm(new ThreeDFormRequest(
            amount: $amount,
            card: $this->card(),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            order: new Order('SIP-10045'),
        ));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testVakifKatilimPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Vakıf Katılım amount must be greater than 0.');
        (new VakifKatilimGateway($this->vakifKatilimConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testSetcardPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Setcard amount must be greater than 0.');
        (new SetcardGateway($this->setcardConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testMultinetPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Multinet amount must be greater than 0.');
        (new MultinetGateway($this->multinetConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testTicketPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Ticket amount must be greater than 0.');
        (new TicketGateway($this->ticketConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testTokenFlexPayRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('TokenFlex amount must be greater than 0.');
        (new TokenFlexGateway($this->tokenflexConfig()))->pay(new PaymentRequest(
            amount: $amount,
            order: new Order('sale-1001'),
            paymentCode: '123456',
        ));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testMokaPayRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Moka amount must be greater than 0.');
        (new MokaGateway($this->mokaConfig()))->pay(new PaymentRequest(
            amount: $amount,
            order: new Order('SIP-10045'),
        ));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPluxeePayRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Pluxee amount must be greater than 0.');
        (new PluxeeGateway($this->pluxeeConfig()))->pay(new PaymentRequest(
            amount: $amount,
            order: new Order('sale-1001'),
            phone: '5555555555',
            otpCode: '413256',
        ));
    }

    public function testNestPayRefundAndPartialRefundRejectNonPositiveAmount(): void
    {
        $gateway = new AkbankNestpayGateway($this->nestpayApiConfig());

        try {
            $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP-10045', amount: 0));
            $this->fail('NestPay refund amount 0 must fail.');
        } catch (RefundException $e) {
            $this->assertSame('NestPay refund amount must be greater than 0.', $e->getMessage());
        }

        $this->expectException(RefundException::class);
        $gateway->partialRefund(new PartialRefundRequest(referenceTransactionId: 'SIP-10045', amount: -50));
    }

    public function testPayFlexRefundAndCaptureRejectNonPositiveAmount(): void
    {
        $gateway = new VakifbankPayflexGateway($this->payflexConfig());

        try {
            $gateway->refund(new RefundRequest(referenceTransactionId: 'tx-1', amount: 0, clientIp: '1.1.1.1'));
            $this->fail('PayFlex refund amount 0 must fail.');
        } catch (RefundException) {
        }

        try {
            $gateway->partialRefund(new PartialRefundRequest(referenceTransactionId: 'tx-1', amount: -10, clientIp: '1.1.1.1'));
            $this->fail('PayFlex partial refund negative amount must fail.');
        } catch (RefundException) {
        }

        $this->expectException(CaptureException::class);
        $gateway->capture(new CaptureRequest(referenceTransactionId: 'tx-1', amount: 0, clientIp: '1.1.1.1'));
    }

    public function testNestPayFormConvertsMinorUnitsAndInstallments(): void
    {
        $form = (new AkbankNestpayGateway($this->nestpayConfig()))->createPaymentForm(
            $this->form(14990),
            3,
        );

        $this->assertSame('149.90', $form->fields['amount']);
        $this->assertSame('949', $form->fields['currency']);
        $this->assertSame('3', $form->fields['Instalment']);
        $this->assertSame(14990, $form->amount);
    }

    public function testNestPayFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('NestPay currency [ABC] is not supported.');
        (new AkbankNestpayGateway($this->nestpayConfig()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
            currency: 'ABC',
        ));
    }

    public function testNestPayFormAcceptsJpyAndStillFormatsTwoDecimals(): void
    {
        $form = (new AkbankNestpayGateway($this->nestpayConfig()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
            currency: 'JPY',
        ));

        $this->assertSame('392', $form->fields['currency']);
        $this->assertSame('149.90', $form->fields['amount']);
    }

    public function testPayFlexSaleRejectsInstallmentBelowOne(): void
    {
        $this->expectException(GatewayException::class);
        $this->payflexGateway([
            new Response(200, [], $this->payflexSuccessXml()),
        ])->pay(new PaymentRequest(
            amount: 1050,
            card: $this->card(),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
            installment: 0,
        ));
    }

    public function testPayFlexSaleSendsInstallmentCount(): void
    {
        $gateway = $this->payflexGateway([
            new Response(200, [], $this->payflexSuccessXml('3')),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1050,
            card: $this->card(),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
            installment: 3,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame(3, $response->installment);
        $this->assertStringContainsString('<NumberOfInstallments>3</NumberOfInstallments>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<CurrencyAmount>10.50</CurrencyAmount>', (string) $this->history[0]['request']->getBody());
    }

    public function testPayFlexFailedSaleThrowsPaymentException(): void
    {
        $gateway = $this->payflexGateway([
            new Response(200, [], '<VposResponse><ResultCode>0001</ResultCode><ResultDetail>Declined</ResultDetail></VposResponse>'),
        ]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: 1050,
                card: $this->card(),
                order: new Order('order-1001'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('Declined PayFlex sale must fail.');
        } catch (PaymentException $e) {
            $this->assertSame('Declined', $e->getMessage());
            $this->assertSame('0001', $e->context()['ResultCode'] ?? null);
        }
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPayFlexSaleRejectsNonPositiveAmount(int $amount): void
    {
        $gateway = $this->payflexGateway([]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: $amount,
                card: $this->card(),
                order: new Order('order-zero'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('PayFlex sale must reject a non-positive amount.');
        } catch (PaymentException $e) {
            $this->assertSame('PayFlex amount must be greater than 0.', $e->getMessage());
        }

        $this->assertSame([], $this->history);
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPayFlexPreAuthRejectsNonPositiveAmount(int $amount): void
    {
        $gateway = $this->payflexGateway([]);

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('PayFlex amount must be greater than 0.');
        $gateway->preAuth(new \OmniPayment\Models\Request\PreAuthRequest(
            amount: $amount,
            card: $this->card(),
            order: new Order('order-pre'),
            clientIp: '1.1.1.1',
        ));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testNestPayNonSecureSaleRejectsNonPositiveAmount(int $amount): void
    {
        $gateway = new AkbankNestpayGateway($this->nestpayApiConfig() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([]),
        ]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: $amount,
                card: $this->card(),
                order: new Order('SIP-ZERO'),
            ));
            $this->fail('NestPay non-secure sale must reject a non-positive amount.');
        } catch (PaymentException $e) {
            $this->assertSame('NestPay amount must be greater than 0.', $e->getMessage());
        }

        $this->assertSame([], $this->history);
    }

    #[DataProvider('negativeAmountProvider')]
    public function testNestPayCaptureRejectsNegativeAmount(int $amount): void
    {
        $gateway = new AkbankNestpayGateway($this->nestpayApiConfig(), [
            'guzzle' => $this->guzzle([]),
        ]);

        try {
            $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP-10045', amount: $amount));
            $this->fail('NestPay capture must reject a negative amount.');
        } catch (CaptureException $e) {
            $this->assertSame('NestPay capture amount must be greater than 0.', $e->getMessage());
        }

        $this->assertSame([], $this->history);
    }

    public function testNestPayCaptureWithZeroAmountOmitsTotalForFullCapture(): void
    {
        $gateway = new AkbankNestpayGateway($this->nestpayApiConfig(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], '<CC5Response><Response>Approved</Response><ProcReturnCode>00</ProcReturnCode><OrderId>SIP-10045</OrderId><TransId>TX-CAP</TransId></CC5Response>'),
            ]),
        ]);

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP-10045', amount: 0));

        $this->assertTrue($capture->success);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<Type>PostAuth</Type>', $body);
        $this->assertStringNotContainsString('<Total>', $body);
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPayTrPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('PayTR amount must be greater than 0.');
        (new PayTrGateway($this->paytrConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testParamPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Param amount must be greater than 0.');
        (new ParamGateway($this->paramConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testSipayPaymentFormRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Sipay amount must be greater than 0.');
        (new SipayGateway($this->sipayConfig()))->createPaymentForm($this->form($amount));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testPaycellPayRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Paycell amount must be greater than 0.');
        (new PaycellGateway($this->paycellConfig()))->pay(new PaymentRequest(
            amount: $amount,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testParatikaPayRejectsNonPositiveAmount(int $amount): void
    {
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('Paratika amount must be greater than 0.');
        (new ParatikaGateway($this->paratikaConfig() + ['allow_non_secure' => true]))->pay(new PaymentRequest(
            amount: $amount,
            card: $this->card(),
            order: new Order('SIP10045'),
        ));
    }

    private function form(int $amount): PaymentFormRequest
    {
        return new PaymentFormRequest(
            amount: $amount,
            order: new Order('SIP-10045'),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
        );
    }

    private function card(): Card
    {
        return new Card('5521010140829928', '12', '2029', '000');
    }

    /**
     * @return array<string, mixed>
     */
    private function nestpayConfig(): array
    {
        return [
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function nestpayApiConfig(): array
    {
        return $this->nestpayConfig() + [
            'username' => 'api-user',
            'password' => 'api-pass',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payforConfig(): array
    {
        return [
            'merchant_id' => '085300000009704',
            'user_code' => 'api-user',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function akbankConfig(): array
    {
        return [
            'merchant_safe_id' => str_repeat('A', 32),
            'terminal_safe_id' => str_repeat('B', 32),
            'secret_key' => 'test-secret',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function garantiConfig(): array
    {
        return [
            'merchant_id' => '7000679',
            'terminal_id' => '30691297',
            'password' => 'test-password',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function denizbankConfig(): array
    {
        return [
            'merchant_id' => '3123',
            'user_code' => 'api-user',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function iyzicoConfig(): array
    {
        return [
            'api_key' => 'sandbox-api-key',
            'secret_key' => 'test-secret-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function posnetConfig(): array
    {
        return [
            'merchant_id' => '6706598320',
            'terminal_id' => '67005551',
            'posnet_id' => '9644',
            'enc_key' => '10,10,10,10,10,10,10,10',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function posnetV1Config(): array
    {
        return [
            'merchant_id' => '6700000001',
            'terminal_id' => '67000001',
            'posnet_id' => '1010000000000001',
            'enc_key' => '10,10,10,10,10,10,10,10',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kuveytConfig(): array
    {
        return [
            'merchant_id' => '496',
            'customer_id' => '400235',
            'username' => 'apitest',
            'password' => 'api123',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vakifKatilimConfig(): array
    {
        return [
            'merchant_id' => '100',
            'customer_id' => '200',
            'username' => 'apiuser',
            'password' => 'api-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function setcardConfig(): array
    {
        return [
            'merchant_id' => '111111',
            'terminal_id' => '55555555',
            'store_key' => 'store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function multinetConfig(): array
    {
        return [
            'merchant_id' => '123',
            'terminal_id' => '555555',
            'salt_key' => 'salt-key',
            'token' => 'user-token',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketConfig(): array
    {
        return [
            'merchant_no' => 'merchant',
            'terminal_no' => 'terminal',
            'password' => 'dummy-password',
            'hash_key' => 'key',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenflexConfig(): array
    {
        return [
            'merchant_no' => 10001,
            'terminal_no' => 20002,
            'username' => 'oas-user',
            'password' => 'oas-pass',
            'ois_username' => 'ois-user',
            'ois_password' => 'ois-pass',
            'test_mode' => true,
            'status_poll_delay_ms' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pluxeeConfig(): array
    {
        return [
            'username' => 'demo-user',
            'password' => 'demo-pass',
            'merchant_no' => '133938',
            'terminal_no' => '531098',
            'payment_key' => 'dummy-pluxee-public-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mokaConfig(): array
    {
        return [
            'dealer_code' => '250',
            'username' => 'testuser',
            'password' => 'secret',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'client_ip' => '195.155.96.234',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payflexConfig(): array
    {
        return [
            'merchant_id' => '000100000013506',
            'password' => '123456',
            'terminal_no' => 'VP000579',
            'test_mode' => true,
            'allow_non_secure' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paytrConfig(): array
    {
        return [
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
     * @return array<string, mixed>
     */
    private function paramConfig(): array
    {
        return [
            'merchant_id' => '10738',
            'username' => 'Test',
            'password' => 'Test',
            'guid' => 'GUID-SECRET',
            'terminal_id' => '10738',
            'test_mode' => true,
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sipayConfig(): array
    {
        return [
            'app_id' => 'app-id',
            'app_secret' => 'app-secret',
            'merchant_key' => 'merchant-key',
            'success_url' => 'https://merchant.example/ok',
            'error_url' => 'https://merchant.example/fail',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paycellConfig(): array
    {
        return [
            'application_name' => 'PAYCELLTEST',
            'application_pwd' => 'PaycellTestPassword',
            'secure_code' => 'PAYCELL12345',
            'merchant_code' => '9998',
            'msisdn' => '5551112233',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paratikaConfig(): array
    {
        return [
            'merchant' => '10000000',
            'merchant_user' => 'api@merchant.test',
            'merchant_password' => 'secret',
            'secret_key' => 'hash-secret',
            'test_mode' => true,
        ];
    }

    /**
     * @param list<Response> $responses
     */
    private function payflexGateway(array $responses): VakifbankPayflexGateway
    {
        return new VakifbankPayflexGateway($this->payflexConfig(), [
            'guzzle' => $this->guzzle($responses),
        ]);
    }

    private function payflexSuccessXml(?string $installment = null): string
    {
        $installmentXml = $installment !== null ? "<NumberOfInstallments>{$installment}</NumberOfInstallments>" : '';

        return '<VposResponse><ResultCode>0000</ResultCode><ResultDetail>OK</ResultDetail><TransactionId>tx-sale-1</TransactionId>' . $installmentXml . '</VposResponse>';
    }

    /**
     * @param list<Response> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient([
            'handler' => $stack,
            'http_errors' => false,
        ]);
    }
}
