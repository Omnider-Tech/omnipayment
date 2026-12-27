<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Security;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\SensitiveDataSanitizer;
use PHPUnit\Framework\TestCase;

final class SensitiveDataSanitizerTest extends TestCase
{
    private const PAN = '5521010140829928';
    private const CVV = '000';

    public function testNestedArrayRedactsSecretsAndDropsCvv(): void
    {
        $sanitized = SensitiveDataSanitizer::context([
            'card' => [
                'cardNumber' => self::PAN,
                'cvv' => self::CVV,
                'holder' => 'TEST USER',
            ],
            'auth' => [
                'password' => 'merchant-pass',
                'store_key' => 'store-secret',
                'api_key' => 'api-secret',
                'secret_key' => 'secret-value',
                'access_token' => 'access-secret',
                'Authorization' => 'Bearer access-secret',
            ],
        ]);

        $encoded = json_encode($sanitized, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString(self::PAN, $encoded);
        $this->assertStringNotContainsString(self::CVV, $encoded);
        $this->assertStringNotContainsString('merchant-pass', $encoded);
        $this->assertStringNotContainsString('store-secret', $encoded);
        $this->assertStringNotContainsString('api-secret', $encoded);
        $this->assertStringNotContainsString('secret-value', $encoded);
        $this->assertStringNotContainsString('access-secret', $encoded);
        $this->assertArrayNotHasKey('cvv', $sanitized['card']);
        $this->assertSame('TEST USER', $sanitized['card']['holder']);
    }

    public function testJsonXmlAndFormBodiesAreSanitized(): void
    {
        $json = SensitiveDataSanitizer::text('{"pan":"' . self::PAN . '","cvv":"' . self::CVV . '","ok":true}');
        $xml = SensitiveDataSanitizer::text('<CC5Request><Number>' . self::PAN . '</Number><Cvv2Val>' . self::CVV . '</Cvv2Val><Password>api-pass</Password></CC5Request>');
        $form = SensitiveDataSanitizer::text('Pan=' . self::PAN . '&Cvv=' . self::CVV . '&Password=merchant-pass&Amount=10.50');

        $this->assertNotNull($json);
        $this->assertNotNull($xml);
        $this->assertNotNull($form);
        $this->assertStringNotContainsString(self::PAN, $json . $xml . $form);
        $this->assertStringNotContainsString(self::CVV, $json . $xml . $form);
        $this->assertStringNotContainsString('api-pass', (string) $xml);
        $this->assertStringNotContainsString('merchant-pass', (string) $form);
        $this->assertStringContainsString('10.50', (string) $form);
    }

    public function testUnsanitizableRawBodyIsOmitted(): void
    {
        $this->assertNull(SensitiveDataSanitizer::text("binary\0payload"));
        $this->assertNull(SensitiveDataSanitizer::text('<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><r>&xxe;</r>'));
    }

    public function testGatewayExceptionSanitizesContextWithoutMutatingOriginal(): void
    {
        $original = [
            'pan' => self::PAN,
            'cv2' => self::CVV,
            'Password' => 'api-pass',
            'orderId' => 'SIP-10045',
        ];

        $exception = new GatewayException('failed', $original);

        $this->assertSame(self::PAN, $original['pan']);
        $this->assertSame(self::CVV, $original['cv2']);
        $this->assertSame('api-pass', $original['Password']);
        $this->assertSame('[redacted]', $exception->context()['pan'] ?? null);
        $this->assertArrayNotHasKey('cv2', $exception->context());
        $this->assertSame('[redacted]', $exception->context()['Password'] ?? null);
        $this->assertSame('SIP-10045', $exception->context()['orderId'] ?? null);
    }

    public function testSanitizerDoesNotChangeHashInputPayload(): void
    {
        $payload = [
            'clientid' => '100200300',
            'oid' => 'SIP-10045',
            'amount' => '149.90',
            'pan' => self::PAN,
            'cv2' => self::CVV,
        ];
        $copy = $payload;
        SensitiveDataSanitizer::context($payload);

        $this->assertSame($copy, $payload);
    }
}
