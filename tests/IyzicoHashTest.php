<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Support\Hash\IyzicoHash;
use PHPUnit\Framework\TestCase;

final class IyzicoHashTest extends TestCase
{
    public function testAuthorizationAndResponseSignatureFollowIyzicoRules(): void
    {
        $hash = new IyzicoHash();
        $body = '{"locale":"tr","binNumber":"535805","conversationId":"docsTest-v1"}';
        $randomKey = '123456789';
        $secret = 'sandbox-secret';

        $authorization = $hash->authorization('sandbox-api', $secret, '/payment/bin/check', $body, $randomKey);
        $this->assertStringStartsWith('IYZWSv2 ', $authorization);

        $decoded = base64_decode(substr($authorization, 8), true);
        $this->assertIsString($decoded);
        $signature = hash_hmac('sha256', $randomKey . '/payment/bin/check' . $body, $secret);
        $this->assertSame(
            'apiKey:sandbox-api&randomKey:123456789&signature:' . $signature,
            $decoded,
        );

        $response = $hash->responseSignature(['conversationId', 'token-1'], $secret);
        $this->assertSame(hash_hmac('sha256', 'conversationId:token-1', $secret), $response);
        $this->assertTrue($hash->verify($response, $response));
        $this->assertFalse($hash->verify($response, 'invalid'));
        $this->assertSame('/payment/iyzipos/checkoutform/initialize/auth/ecom', $hash->uriPath('https://sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/auth/ecom'));
    }
}
