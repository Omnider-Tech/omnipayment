<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\SetcardHash;
use PHPUnit\Framework\TestCase;

final class SetcardHashTest extends TestCase
{
    public function testGenerateUsesIso88599Sha256AndBase64(): void
    {
        $hash = new SetcardHash();
        $raw = '111111' . '55555555' . '1234567890123456' . '43.87' . 'store-key';
        $bytes = mb_convert_encoding($raw, 'ISO-8859-9', 'UTF-8');
        $expected = base64_encode(hash('sha256', is_string($bytes) ? $bytes : $raw, true));

        $this->assertSame($expected, $hash->generate($raw));
        $this->assertSame($expected, $hash->generateFrom(['111111', '55555555', '1234567890123456', '43.87', 'store-key']));
        $this->assertTrue($hash->verify($raw, $expected));
        $this->assertFalse($hash->verify($raw, 'invalid'));
        $this->assertNotSame(hash('sha256', $raw), $hash->generate($raw));
    }
}
