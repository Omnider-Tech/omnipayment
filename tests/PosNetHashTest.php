<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\PosNetHash;
use OmniPayment\Support\Hash\PosNetV1Hash;
use PHPUnit\Framework\TestCase;

final class PosNetHashTest extends TestCase
{
    public function testPosNetMacFollowsOfficialSha256Rule(): void
    {
        $hash = new PosNetHash();
        $first = $hash->firstHash('10,10,10,10,10,10,10,10', '67005551');
        $this->assertSame(base64_encode(hash('sha256', '10,10,10,10,10,10,10,10;67005551', true)), $first);

        $mac = $hash->mac('YKB_TST_190620093100_024', '175', 'TL', '6706598320', '10,10,10,10,10,10,10,10', '67005551');
        $this->assertSame(
            base64_encode(hash('sha256', 'YKB_TST_190620093100_024;175;TL;6706598320;' . $first, true)),
            $mac,
        );
        $this->assertTrue($hash->verify($mac, $mac));
    }

    public function testPosNetV1MacConcatenatesNamedFields(): void
    {
        $hash = new PosNetV1Hash();
        $mac = $hash->formMac('6700000001', '67000001', '14990', '10,10,10,10,10,10,10,10', '5400637500005263', '111', '3012');
        $this->assertSame(
            base64_encode(hash('sha256', '670000000167000001540063750000526311130121499010,10,10,10,10,10,10,10', true)),
            $mac,
        );

        $fromParams = $hash->fromParams([
            'MerchantNo' => '6700000001',
            'TerminalNo' => '67000001',
            'CardInformationData' => [
                'CardNo' => '5400637500005263',
                'Cvc2' => '111',
                'ExpireDate' => '3012',
            ],
            'Amount' => '14990',
        ], 'MerchantNo:TerminalNo:CardNo:Cvc2:ExpireDate:Amount', '10,10,10,10,10,10,10,10');
        $this->assertSame($mac, $fromParams);
    }
}
