<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\NestPayHash;
use PHPUnit\Framework\TestCase;

final class NestPayHashTest extends TestCase
{
    public function testGenerateFollowsVer3Rules(): void
    {
        $hash = new NestPayHash();
        $fields = [
            'b' => 'x|y',
            'A' => 'a\\b',
            'hash' => 'zzz',
            'encoding' => 'utf-8',
            'c10' => '2',
            'c2' => '1',
            'NationalIdNo' => '1',
        ];
        $expected = base64_encode(hash('sha512', 'a\\\\b|x\\|y|1|2|KEY\\|1', true));

        $this->assertSame($expected, $hash->generate($fields, 'KEY|1'));
        $this->assertTrue($hash->verify($fields, $expected, 'KEY|1'));
        $this->assertFalse($hash->verify($fields, 'invalid', 'KEY|1'));
        $this->assertSame('ab+cd/ef=', $hash->normalize('ab%2Bcd/ef='));
    }
}
