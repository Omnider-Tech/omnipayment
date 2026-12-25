<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\InterPosHash;
use PHPUnit\Framework\TestCase;

final class InterPosHashTest extends TestCase
{
    public function testFormAndCallbackHashesFollowInterPosRules(): void
    {
        $hash = new InterPosHash();
        $fields = [
            'ShopCode' => '3123',
            'OrderId' => 'SIP-1',
            'PurchAmount' => '149.90',
            'OkUrl' => 'https://shop.test/r',
            'FailUrl' => 'https://shop.test/r',
            'TxnType' => 'Auth',
            'InstallmentCount' => '3',
            'Rnd' => 'abc',
        ];

        $form = $hash->generateForm($fields, '12345678');
        $this->assertSame(base64_encode(sha1('3123SIP-1149.90https://shop.test/rhttps://shop.test/rAuth3abc12345678', true)), $form);

        $payload = [
            'ShopCode' => '3123',
            'OrderId' => 'SIP-1',
            'PurchAmount' => '149.90',
            'ProcReturnCode' => '00',
            '3DStatus' => '1',
            'HASHPARAMS' => 'ShopCode:OrderId:PurchAmount:ProcReturnCode:3DStatus:',
        ];
        $callback = $hash->generateCallback($payload, '12345678');
        $this->assertSame(base64_encode(sha1('3123SIP-1149.9000112345678', true)), $callback);
        $this->assertTrue($hash->verify($callback, $callback));
        $this->assertFalse($hash->verify('invalid', $callback));
        $this->assertTrue($hash->hashParamsIncludeOrderId($payload));
        $this->assertFalse($hash->hashParamsIncludeOrderId(['HASHPARAMS' => 'ShopCode:PurchAmount:']));
        $this->assertSame('ab+cd/ef=', $hash->normalize('ab%2Bcd/ef='));
    }
}
