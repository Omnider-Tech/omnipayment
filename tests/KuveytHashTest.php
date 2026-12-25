<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\KuveytHash;
use PHPUnit\Framework\TestCase;

final class KuveytHashTest extends TestCase
{
    public function testRequestCallbackAndProvisionHashesFollowKuveytRules(): void
    {
        $hash = new KuveytHash();
        $hashedPassword = base64_encode(sha1('api123', true));
        $this->assertSame($hashedPassword, $hash->hashedPassword('api123'));

        $request = $hash->generateRequest('496', 'SIP-1', '14990', 'https://shop.test/ok', 'https://shop.test/fail', 'apitest', 'api123');
        $this->assertSame(
            base64_encode(sha1('496SIP-114990https://shop.test/okhttps://shop.test/failapitest' . $hashedPassword, true)),
            $request,
        );

        $provision = $hash->generateProvision('496', 'SIP-1', '14990', 'apitest', 'api123');
        $this->assertSame(
            base64_encode(sha1('496SIP-114990apitest' . $hashedPassword, true)),
            $provision,
        );

        $callback = $hash->generateCallback('SIP-1', '00', '40790217', 'api123');
        $this->assertSame(
            base64_encode(sha1('SIP-10040790217' . $hashedPassword, true)),
            $callback,
        );
        $this->assertTrue($hash->verify($callback, $callback));
        $this->assertFalse($hash->verify('invalid', $callback));
    }
}
