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

    public function testAuthorizationMatchesOfficialSdkGeneratorForSameInputs(): void
    {
        $hash = new IyzicoHash();
        $secret = 'sandbox-secret';
        $randomKey = '123456789';
        $binBody = '{"locale":"tr","binNumber":"535805","conversationId":"docsTest-v1"}';
        $checkoutBody = '{"locale":"tr","conversationId":"SIP-10045","token":"token-1"}';
        $refundBody = '{"locale":"tr","conversationId":"24478123","paymentId":"24478123","price":"149.90","currency":"TRY","ip":"127.0.0.1"}';
        $blacklistBody = '{"locale":"tr","conversationId":"iyzico","cardUserKey":"user-1","cardToken":"token-1"}';
        $loyaltyBody = '{"locale":"tr","conversationId":"loyalty","currency":"TRY","paymentCard":{"cardNumber":"5528790000000008"}}';

        $pathCases = [
            ['/payment/bin/check', $binBody],
            ['/payment/iyzipos/checkoutform/initialize/auth/ecom', $checkoutBody],
            ['/payment/iyzipos/checkoutform/auth/ecom/detail', $checkoutBody],
            ['/payment/cancel', '{"locale":"tr","conversationId":"24478123","paymentId":"24478123","ip":"127.0.0.1"}'],
            ['/v2/payment/refund', $refundBody],
            ['/cardstorage/blacklist/card', $blacklistBody],
            ['/payment/loyalty/inquire', $loyaltyBody],
            ['/payment/bkm/initialize', $checkoutBody],
        ];
        foreach ($pathCases as [$path, $body]) {
            $this->assertSame(
                $this->officialAuthorization($path, 'sandbox-api', $secret, $randomKey, $body),
                $hash->authorization('sandbox-api', $secret, $path, $body, $randomKey),
                $path,
            );
        }

        $fullUriCases = [
            ['https://sandbox-api.iyzipay.com/v2/reporting/payment/details?paymentId=24478123', ''],
            ['https://sandbox-api.iyzipay.com/v2/reporting/payment/transactions?page=1&transactionDate=2025-12-16', ''],
            ['https://sandbox-api.iyzipay.com/v2/iyzilink/products/LINK1?locale=tr', ''],
            ['https://sandbox-api.iyzipay.com/v2/subscription/products?locale=tr', '{"name":"productName"}'],
            ['https://sandbox-api.iyzipay.com/v2/ucs/init', '{"email":"email@example.com"}'],
        ];
        foreach ($fullUriCases as [$uri, $body]) {
            $this->assertSame(
                $this->officialAuthorization($uri, 'sandbox-api', $secret, $randomKey, $body),
                $hash->authorization('sandbox-api', $secret, $hash->uriPath($uri), $body, $randomKey),
                $uri,
            );
        }
    }

    public function testOfficialSdkPathAndFullUriInputsAreNotInterchangeable(): void
    {
        $hash = new IyzicoHash();
        $secret = 'sandbox-secret';
        $randomKey = '123456789';
        $body = '{"locale":"tr","binNumber":"535805","conversationId":"docsTest-v1"}';
        $path = '/payment/bin/check';
        $fullUri = 'https://sandbox-api.iyzipay.com/payment/bin/check';

        $pathAuthorization = $hash->authorization('sandbox-api', $secret, $path, $body, $randomKey);
        $this->assertSame($this->officialAuthorization($path, 'sandbox-api', $secret, $randomKey, $body), $pathAuthorization);
        $this->assertNotSame($this->officialAuthorization($fullUri, 'sandbox-api', $secret, $randomKey, $body), $pathAuthorization);
        $this->assertNotSame(
            $hash->authorization('sandbox-api', $secret, '/payment/iyzipos/checkoutform/auth/ecom/detail/', '{"token":"token-1"}', $randomKey),
            $hash->authorization('sandbox-api', $secret, '/payment/iyzipos/checkoutform/auth/ecom/detail', '{"token":"token-1"}', $randomKey),
        );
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

    private function officialAuthorization(string $uri, string $apiKey, string $secretKey, string $randomKey, string $body): string
    {
        $signature = hash_hmac('sha256', $randomKey . $this->officialPayload($uri, $body), $secretKey);

        return 'IYZWSv2 ' . base64_encode('apiKey:' . $apiKey . '&randomKey:' . $randomKey . '&signature:' . $signature);
    }

    private function officialPayload(string $uri, string $body): string
    {
        $uriPath = $uri;
        $startsWithV2 = strpos($uri, '.com/v2');
        $startNumber = strpos($uri, '/v2');
        $endNumber = strpos($uri, '?');

        if ($startNumber !== false && $startsWithV2 !== false) {
            if (strpos($uri, 'subscription') !== false || strpos($uri, 'ucs') !== false) {
                $endNumber = strlen($uri);
                if (strpos($uri, '?') !== false) {
                    $endNumber = strpos($uri, '?');
                }
            }
            $endNumber = (int) $endNumber - $startNumber;
            $uriPath = substr($uri, $startNumber, $endNumber);
        }

        if ($body !== '' && $body !== '[]') {
            $uriPath .= $body;
        }

        return $uriPath;
    }
}
