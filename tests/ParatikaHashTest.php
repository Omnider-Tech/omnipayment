<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\ParatikaHash;
use OmniPayment\Support\Hash\PaycellHash;
use PHPUnit\Framework\TestCase;

final class ParatikaHashTest extends TestCase
{
    public function testParatikaCallbackHashUsesPipeSeparatedSha512(): void
    {
        $hash = new ParatikaHash();
        $value = $hash->callback('SIP10045', 'SIP10045', 'TOKEN1', '00', 'rnd', 'secret');
        $this->assertSame(hash('sha512', 'SIP10045|SIP10045|TOKEN1|00|rnd|secret'), $value);
        $this->assertTrue($hash->verify($value, $value));
    }

    public function testPaycellHashUppercasesThenSha256Base64(): void
    {
        $hash = new PaycellHash();
        $security = base64_encode(hash('sha256', 'PAYCELLTESTPASSWORDPAYCELLTEST', true));
        $expected = base64_encode(hash('sha256', strtoupper('PAYCELLTEST' . 'TX1' . '20261225120000000' . 'PAYCELL12345' . strtoupper($security)), true));
        $this->assertSame($expected, $hash->hashData('PAYCELLTEST', 'PaycellTestPassword', 'TX1', '20261225120000000', 'PAYCELL12345'));
    }
}
