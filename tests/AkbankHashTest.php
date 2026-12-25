<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\AkbankHash;
use PHPUnit\Framework\TestCase;

final class AkbankHashTest extends TestCase
{
    public function testGenerateUsesHmacSha512AndBase64(): void
    {
        $hash = new AkbankHash();
        $raw = '3D_PAY_HOSTING' . '3000' . 'merchant' . 'terminal';
        $expected = base64_encode(hash_hmac('sha512', $raw, 'test-secret', true));

        $this->assertSame($expected, $hash->generate($raw, 'test-secret'));
        $this->assertSame($expected, $hash->generateFrom(['3D_PAY_HOSTING', '3000', 'merchant', 'terminal'], 'test-secret'));
        $this->assertTrue($hash->verify($raw, $expected, 'test-secret'));
        $this->assertFalse($hash->verify($raw, 'invalid', 'test-secret'));
        $this->assertNotSame(hash_hmac('sha512', $raw, 'test-secret'), $hash->generate($raw, 'test-secret'));
    }

    public function testNormalizeHashDecodesAndRestoresPlus(): void
    {
        $hash = new AkbankHash();

        $this->assertSame('ab+cd/ef=', $hash->normalizeHash('ab+cd/ef='));
        $this->assertSame('ab+cd/ef=', $hash->normalizeHash('ab%2Bcd/ef='));
        $this->assertSame('ab+cd/ef=', $hash->normalizeHash('ab cd/ef='));
        $this->assertSame('responseCode+orderId', $hash->normalizeHashParams('responseCode%2BorderId'));
        $this->assertSame('responseCode+orderId', $hash->normalizeHashParams('responseCode+orderId'));
    }
}
