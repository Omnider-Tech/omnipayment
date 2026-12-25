<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\PayForHash;
use PHPUnit\Framework\TestCase;

final class PayForHashTest extends TestCase
{
    public function testFormAndCallbackHashesFollowPayForRules(): void
    {
        $hash = new PayForHash();
        $fields = [
            'MbrId' => '5',
            'OrderId' => 'SIP-1',
            'PurchAmount' => '149.9',
            'OkUrl' => 'https://shop.test/r',
            'FailUrl' => 'https://shop.test/r',
            'TxnType' => 'Auth',
            'InstallmentCount' => '3',
            'Rnd' => 'abc',
        ];

        $form = $hash->generateForm($fields, '12345678');
        $this->assertSame(base64_encode(sha1('5SIP-1149.9https://shop.test/rhttps://shop.test/rAuth3abc12345678', true)), $form);

        $callback = $hash->generateCallback('085300000009704', '12345678', 'SIP-1', 'P12345', '00', '1', 'PF1', 'QNB_API');
        $this->assertSame(base64_encode(sha1('08530000000970412345678SIP-1P12345001PF1QNB_API', true)), $callback);
        $this->assertTrue($hash->verify($callback, $callback));
        $this->assertFalse($hash->verify('invalid', $callback));
        $this->assertSame('ab+cd/ef=', $hash->normalize('ab%2Bcd/ef='));
    }
}
