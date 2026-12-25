<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\VakifKatilimHash;
use PHPUnit\Framework\TestCase;

final class VakifKatilimHashTest extends TestCase
{
    public function testRequestAndCallbackHashesFollowVakifKatilimRules(): void
    {
        $hash = new VakifKatilimHash();
        $hashedPassword = base64_encode(sha1('secret', true));
        $this->assertSame($hashedPassword, $hash->hashedPassword('secret'));

        $request = $hash->generateRequest('100', 'SIP-1', '14990', 'https://shop.test/ok', 'https://shop.test/fail', 'apiuser', 'secret');
        $this->assertSame(
            base64_encode(sha1('100SIP-114990https://shop.test/okhttps://shop.test/failapiuser' . $hashedPassword, true)),
            $request,
        );

        $callback = $hash->generateCallback('SIP-1', '00', '11830395', 'secret');
        $this->assertSame(
            base64_encode(sha1('SIP-10011830395' . $hashedPassword, true)),
            $callback,
        );
        $this->assertTrue($hash->verify($callback, $callback));
        $this->assertFalse($hash->verify('invalid', $callback));
    }
}
