<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\MultinetHash;
use PHPUnit\Framework\TestCase;

final class MultinetHashTest extends TestCase
{
    public function testGenerateUsesUtf8Sha256AndBase64(): void
    {
        $hash = new MultinetHash();
        $raw = 'salt-key' . '000123' . '555555' . 'order-1001' . '1000TRY' . '142' . 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
        $expected = base64_encode(hash('sha256', $raw, true));

        $this->assertSame($expected, $hash->generate($raw));
        $this->assertSame($expected, $hash->generateFrom([
            'salt-key',
            '000123',
            '555555',
            'order-1001',
            '1000TRY',
            '142',
            'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ]));
        $this->assertTrue($hash->verify($raw, $expected));
        $this->assertFalse($hash->verify($raw, 'invalid'));
        $this->assertNotSame(hash('sha256', $raw), $hash->generate($raw));
    }

    public function testNormalizeResponseSignDecodesAndRestoresPlus(): void
    {
        $hash = new MultinetHash();

        $this->assertSame('ab+cd/ef=', $hash->normalizeResponseSign('ab+cd/ef='));
        $this->assertSame('ab+cd/ef=', $hash->normalizeResponseSign('ab%2Bcd/ef='));
        $this->assertSame('ab+cd/ef=', $hash->normalizeResponseSign('ab cd/ef='));
    }
}
