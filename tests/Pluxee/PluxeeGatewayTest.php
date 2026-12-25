<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Pluxee;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Pluxee\PluxeeGateway;
use OmniPayment\Gateways\Pluxee\Support\PluxeeCrypto;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\TestCase;

final class PluxeeGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    private string $paymentKey;

    private \OpenSSLAsymmetricKey $privateKey;

    protected function setUp(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        $this->paymentKey = base64_encode($details['rsa']['n']);
        $this->privateKey = $key;
    }

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new PluxeeGateway([
            'username' => 'demo',
        ]);
    }

    public function testConstructorRejectsHttpOverride(): void
    {
        $this->expectException(GatewayException::class);
        new PluxeeGateway($this->config() + [
            'login_url' => 'http://payment.partners.uat.pluxee.com.tr/LoginWS.svc',
        ]);
    }

    public function testTestModeSelectsUatEndpoints(): void
    {
        $gateway = new PluxeeGateway($this->config());
        $this->assertSame('pluxee', $gateway->name());
        $this->assertSame('https://payment.partners.uat.pluxee.com.tr/LoginWS.svc', $this->urlOf($gateway, 'loginUrl'));
        $this->assertSame('https://payment.partners.uat.pluxee.com.tr/PaymentWS.svc', $this->urlOf($gateway, 'paymentUrl'));
    }

    public function testPaymentClientFactoryUsesPluxee(): void
    {
        $client = PaymentClient::make('pluxee', $this->config());

        $this->assertSame('pluxee', $client->gateway()->name());
        $this->assertSame('pluxee', PaymentClient::pluxee($this->config())->gateway()->name());
    }

    public function testEncryptOtpUsesRsaOaepUtf16Le(): void
    {
        $encrypted = PluxeeCrypto::encryptOtp('413256', $this->paymentKey);
        $decoded = base64_decode($encrypted, true);
        $this->assertNotFalse($decoded);
        $plain = '';
        $this->assertTrue(openssl_private_decrypt($decoded, $plain, $this->privateKey, OPENSSL_PKCS1_OAEP_PADDING));
        $this->assertSame('413256', mb_convert_encoding($plain, 'UTF-8', 'UTF-16LE'));
    }

    public function testPayEncryptsOtpAndReturnsPaid(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Token' => 'action-token-1']),
                $this->soap('MakePaymentResult', [
                    'ResultCode' => '0',
                    'ResultMessage' => 'İşlem başarılı',
                    'Rrn' => '000010401127',
                    'BatchNo' => '107',
                ]),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 2500,
            currency: 'TRY',
            order: new Order('sale-1001', 'Şube 1'),
            phone: '0555 555 55 55',
            otpCode: '413256',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('000010401127', $response->rrn);
        $this->assertSame('sale-1001', $response->raw['externalRrn']);
        $this->assertArrayNotHasKey('Token', $response->raw);

        $this->assertSame('"http://www.sodexopayment.com/LoginService/2019/04/ILoginWS/LoginWsUser"', $this->history[0]['request']->getHeaderLine('SOAPAction'));
        $loginBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<sod:UserName>demo-user</sod:UserName>', $loginBody);
        $this->assertStringNotContainsString('413256', $loginBody);

        $actionBody = (string) $this->history[1]['request']->getBody();
        $this->assertStringContainsString('<sod:ActionType>SodexoPayment</sod:ActionType>', $actionBody);
        $this->assertStringContainsString('<sod:ExternalProfileId></sod:ExternalProfileId>', $actionBody);

        $payBody = (string) $this->history[2]['request']->getBody();
        $this->assertSame('"http://www.sodexopayment.com/PaymentService/2019/04/IPaymentWS/MakePayment"', $this->history[2]['request']->getHeaderLine('SOAPAction'));
        $this->assertStringContainsString('<sod:TxnType>OtpPayment</sod:TxnType>', $payBody);
        $this->assertStringContainsString('<sod:TxnStatus>N</sod:TxnStatus>', $payBody);
        $this->assertStringContainsString('<sod:Amount>25.00</sod:Amount>', $payBody);
        $this->assertStringContainsString('<sod:Gsm>5555555555</sod:Gsm>', $payBody);
        $this->assertStringContainsString('<sod:ServiceId></sod:ServiceId>', $payBody);
        $this->assertStringContainsString('<sod:ExternalRrn>sale-1001</sod:ExternalRrn>', $payBody);
        $this->assertStringContainsString('<sod:ExternalInfo>Şube 1</sod:ExternalInfo>', $payBody);
        $this->assertStringNotContainsString('413256', $payBody);
        $this->assertStringNotContainsString('demo-pass', (string) json_encode($response->raw));
    }

    public function testPayRetriesWhenActionTokenExpires(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                $this->soap('MakePaymentResult', ['ResultCode' => '33', 'ResultMessage' => 'Token expired']),
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-2']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-2']),
                $this->soap('MakePaymentResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000010401128']),
            ]),
        ]);

        $response = $gateway->pay($this->paymentRequest());

        $this->assertTrue($response->success);
        $this->assertSame('000010401128', $response->rrn);
        $this->assertStringContainsString('<sod:WsToken>action-token-2</sod:WsToken>', (string) $this->history[5]['request']->getBody());
    }

    public function testPayReversesWhenPaymentHasNoResponse(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                new Response(200, ['Content-Type' => 'text/xml'], ''),
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-2']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-2']),
                $this->soap('MakePaymentResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000010401129']),
            ]),
        ]);

        try {
            $gateway->pay($this->paymentRequest());
            $this->fail('PaymentException expected.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('technical reverse', $e->getMessage());
        }

        $this->assertStringContainsString('<sod:TxnStatus>R</sod:TxnStatus>', (string) $this->history[5]['request']->getBody());
        $this->assertStringContainsString('<sod:ExternalRrn>sale-1001</sod:ExternalRrn>', (string) $this->history[5]['request']->getBody());
    }

    public function testPayRejectsInvalidGsm(): void
    {
        $this->expectException(PaymentException::class);
        (new PluxeeGateway($this->config()))->pay(new PaymentRequest(
            amount: 2500,
            order: new Order('sale-1001'),
            phone: '2125555555',
            otpCode: '413256',
        ));
    }

    public function testRefundSendsOriginalRrn(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                $this->soap('MakeRefundResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000000000031']),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: '000010401127',
            amount: 2500,
            transactionId: 'refund-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $body = (string) $this->history[2]['request']->getBody();
        $this->assertStringContainsString('<sod:OriginalRrn>000010401127</sod:OriginalRrn>', $body);
        $this->assertStringContainsString('<sod:Amount>25.00</sod:Amount>', $body);
        $this->assertStringContainsString('<sod:TxnStatus>N</sod:TxnStatus>', $body);
        $this->assertSame('"http://www.sodexopayment.com/PaymentService/2019/04/IPaymentWS/MakeRefund"', $this->history[2]['request']->getHeaderLine('SOAPAction'));
    }

    public function testPartialRefundRequiresAmount(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                $this->soap('MakeRefundResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000000000032']),
            ]),
        ]);

        $response = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: '000010401127',
            amount: 1000,
        ));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('<sod:Amount>10.00</sod:Amount>', (string) $this->history[2]['request']->getBody());
    }

    public function testRefundRequiresAmount(): void
    {
        $this->expectException(RefundException::class);
        (new PluxeeGateway($this->config()))->refund(new RefundRequest(
            referenceTransactionId: '000010401127',
        ));
    }

    public function testReversalUsesLastSaleContext(): void
    {
        $gateway = new PluxeeGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                $this->soap('MakePaymentResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000010401127']),
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-2']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-2']),
                $this->soap('MakePaymentResult', ['ResultCode' => '0', 'ResultMessage' => 'İşlem başarılı', 'Rrn' => '000010401130']),
            ]),
        ]);

        $gateway->pay($this->paymentRequest());
        $response = $gateway->reversal(new ReversalRequest(referenceTransactionId: 'sale-1001'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Reversed, $response->status);
        $this->assertStringContainsString('<sod:TxnStatus>R</sod:TxnStatus>', (string) $this->history[5]['request']->getBody());
    }

    public function testHmacSignatureMismatchFailsPay(): void
    {
        $gateway = new PluxeeGateway($this->config(['hmac_key' => 'demo-hmac']), [
            'guzzle' => $this->guzzle([
                $this->soap('LoginWsUserResult', ['ResultCode' => '0', 'Token' => 'ws-token-1']),
                $this->soap('CreateActionTokenResult', ['ResultCode' => '0', 'Token' => 'action-token-1']),
                $this->soap('MakePaymentResult', [
                    'ResultCode' => '0',
                    'ResultMessage' => 'İşlem başarılı',
                    'Rrn' => '000010401127',
                    'RequestSignature' => 'invalid-signature',
                ]),
            ]),
        ]);

        $this->expectException(PaymentException::class);
        $gateway->pay($this->paymentRequest());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'username' => 'demo-user',
            'password' => 'demo-pass',
            'merchant_no' => '133938',
            'terminal_no' => '531098',
            'payment_key' => $this->paymentKey,
            'test_mode' => true,
        ];
    }

    private function paymentRequest(): PaymentRequest
    {
        return new PaymentRequest(
            amount: 2500,
            order: new Order('sale-1001'),
            phone: '5555555555',
            otpCode: '413256',
        );
    }

    /**
     * @param array<string, string> $fields
     */
    private function soap(string $resultName, array $fields): Response
    {
        $inner = '';
        foreach ($fields as $name => $value) {
            $inner .= '<' . $name . '>' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $name . '>';
        }
        $operation = str_replace('Result', 'Response', $resultName);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<s:Body>'
            . '<' . $operation . '>'
            . '<' . $resultName . '>' . $inner . '</' . $resultName . '>'
            . '</' . $operation . '>'
            . '</s:Body>'
            . '</s:Envelope>';

        return new Response(200, ['Content-Type' => 'text/xml'], $xml);
    }

    private function urlOf(PluxeeGateway $gateway, string $property): string
    {
        $ref = new \ReflectionProperty(PluxeeGateway::class, $property);

        return (string) $ref->getValue($gateway);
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
