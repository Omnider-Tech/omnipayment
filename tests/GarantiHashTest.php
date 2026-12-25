<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\GarantiHash;
use PHPUnit\Framework\TestCase;

final class GarantiHashTest extends TestCase
{
    public function testFormApiAndCallbackHashesFollowGarantiRules(): void
    {
        $hash = new GarantiHash();
        $fields = [
            'terminalid' => '30691297',
            'orderid' => 'SIP-1',
            'txnamount' => '14990',
            'txncurrencycode' => '949',
            'successurl' => 'https://shop.test/ok',
            'errorurl' => 'https://shop.test/fail',
            'txntype' => 'sales',
            'txninstallmentcount' => '',
        ];

        $security = strtoupper(hash('sha1', '123qweASD/' . '030691297'));
        $this->assertSame($security, $hash->securityData('123qweASD/', '30691297'));

        $form = $hash->generateForm($fields, '12345678', '123qweASD/');
        $this->assertSame(
            strtoupper(hash('sha512', '30691297SIP-114990949https://shop.test/okhttps://shop.test/failsales12345678' . $security)),
            $form,
        );

        $api = $hash->generateApi('SIP-1', '30691297', '14990', '949', '123qweASD/');
        $this->assertSame(
            strtoupper(hash('sha512', 'SIP-13069129714990949' . $security)),
            $api,
        );

        $apiWithCard = $hash->generateApi('SIP-1', '30691297', '14990', '949', '123qweASD/', '4282209004348015');
        $this->assertSame(
            strtoupper(hash('sha512', 'SIP-130691297428220900434801514990949' . $security)),
            $apiWithCard,
        );

        $payload = [
            'clientid' => '30691297',
            'oid' => 'SIP-1',
            'authcode' => '123456',
            'procreturncode' => '00',
            'response' => 'Approved',
            'mdstatus' => '1',
            'cavv' => 'cavv',
            'eci' => '02',
            'md' => 'md',
            'rnd' => 'rnd1',
        ];
        $callback = $hash->generateCallback(
            $payload,
            'clientid:oid:authcode:procreturncode:response:mdstatus:cavv:eci:md:rnd:',
            '12345678',
        );
        $this->assertSame(
            strtoupper(hash('sha512', '30691297SIP-112345600Approved1cavv02mdrnd112345678')),
            $callback,
        );
        $this->assertTrue($hash->verify($callback, $callback));
        $this->assertFalse($hash->verify('invalid', $callback));
        $this->assertSame('ab+cd/ef=', $hash->normalize('ab%2Bcd/ef='));
    }
}
