<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Requests;

use OmniPayment\Support\Currency;

final class ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function retrieveCheckout(string $locale, string $conversationId, string $token): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'token' => $token,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function retrievePayment(string $locale, string $conversationId, ?string $paymentId, ?string $paymentConversationId): array
    {
        $payload = [
            'locale' => $locale,
            'conversationId' => $conversationId,
        ];
        if ($paymentId !== null && $paymentId !== '') {
            $payload['paymentId'] = $paymentId;
        }
        if ($paymentConversationId !== null && $paymentConversationId !== '') {
            $payload['paymentConversationId'] = $paymentConversationId;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function cancel(string $locale, string $conversationId, string $paymentId, string $ip): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'paymentId' => $paymentId,
            'ip' => $ip,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function refund(string $locale, string $conversationId, string $paymentId, int $amount, string $currency, string $ip): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'paymentId' => $paymentId,
            'price' => Currency::toDecimal($amount),
            'currency' => strtoupper($currency),
            'ip' => $ip,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function capture(string $locale, string $conversationId, string $paymentId, int $amount, string $currency, string $ip): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'paymentId' => $paymentId,
            'paidPrice' => Currency::toDecimal($amount),
            'currency' => strtoupper($currency),
            'ip' => $ip,
        ];
    }
}
