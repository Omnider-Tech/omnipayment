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

    public function testWebhookSignatureFollowsIyzicoV3Rules(): void
    {
        $hash = new IyzicoHash();
        $secret = 'sandbox-secret';

        $direct = [
            'iyziEventType' => 'API_AUTH',
            'paymentId' => '28157248',
            'iyziPaymentId' => '28157248',
            'paymentConversationId' => 'conversationId',
            'status' => 'SUCCESS',
        ];
        $this->assertSame(
            hash_hmac('sha256', $secret . 'API_AUTH' . '28157248' . 'conversationId' . 'SUCCESS', $secret),
            $hash->webhookSignature($direct, $secret),
        );

        $hpp = [
            'iyziEventType' => 'CHECKOUT_FORM_AUTH',
            'iyziPaymentId' => '28157797',
            'token' => '9895e0e6-cd7e-4635-9c33-fe52c337de09',
            'paymentConversationId' => '123456789',
            'status' => 'SUCCESS',
        ];
        $this->assertSame(
            hash_hmac('sha256', $secret . 'CHECKOUT_FORM_AUTH' . '28157797' . '9895e0e6-cd7e-4635-9c33-fe52c337de09' . '123456789' . 'SUCCESS', $secret),
            $hash->webhookSignature($hpp, $secret),
        );

        $subscription = [
            'iyziEventType' => 'subscription.order.success',
            'subscriptionReferenceCode' => 'ea0362e2-a1c4-4fda-89f0-3758a5c20a28',
            'orderReferenceCode' => 'ae5fcbf8-4fd2-46e5-b199-8f690ae9fae5',
            'customerReferenceCode' => 'ff4052ca-0588-40eb-81a9-848c0c409472',
        ];
        $this->assertSame(
            hash_hmac('sha256', '3404590' . $secret . 'subscription.order.success' . 'ea0362e2-a1c4-4fda-89f0-3758a5c20a28' . 'ae5fcbf8-4fd2-46e5-b199-8f690ae9fae5' . 'ff4052ca-0588-40eb-81a9-848c0c409472', $secret),
            $hash->webhookSignature($subscription, $secret, '3404590'),
        );
        $this->assertSame('abc', $hash->webhookHeader(['X-IYZ-SIGNATURE-V3' => 'abc']));
        $this->assertSame('abc', $hash->webhookHeader(['x-iyz-signature-v3' => ['abc']]));
    }
}
