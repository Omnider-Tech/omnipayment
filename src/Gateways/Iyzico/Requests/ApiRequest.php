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
            'currency' => PaymentFormRequest::requireCurrency($currency)->value,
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
            'currency' => PaymentFormRequest::requireCurrency($currency)->value,
            'ip' => $ip,
        ];
    }

    /**
     * @param array<string, mixed> $paymentCard
     * @param array<string, mixed> $buyer
     * @param array<string, mixed> $billingAddress
     * @param array<string, mixed>|null $shippingAddress
     * @param list<array<string, mixed>> $basketItems
     * @return array<string, mixed>
     */
    public static function payment(
        string $locale,
        string $conversationId,
        int $amount,
        int $paidAmount,
        string $currency,
        int $installment,
        array $paymentCard,
        array $buyer,
        array $billingAddress,
        ?array $shippingAddress,
        array $basketItems,
        ?string $callbackUrl = null,
    ): array {
        $payload = [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'price' => Currency::toDecimal($amount),
            'paidPrice' => Currency::toDecimal($paidAmount),
            'currency' => PaymentFormRequest::requireCurrency($currency)->value,
            'installment' => max(1, $installment),
            'paymentChannel' => 'WEB',
            'basketId' => $conversationId,
            'paymentGroup' => 'PRODUCT',
            'paymentCard' => $paymentCard,
            'buyer' => $buyer,
            'billingAddress' => $billingAddress,
            'basketItems' => $basketItems,
        ];
        if ($shippingAddress !== null) {
            $payload['shippingAddress'] = $shippingAddress;
        }
        if ($callbackUrl !== null && $callbackUrl !== '') {
            $payload['callbackUrl'] = $callbackUrl;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function completeThreeD(
        string $locale,
        string $conversationId,
        string $paymentId,
        int $paidAmount,
        string $currency,
        ?string $conversationData = null,
        bool $legacy = false,
    ): array {
        if ($legacy) {
            return [
                'locale' => $locale,
                'conversationId' => $conversationId,
                'paymentId' => $paymentId,
                'conversationData' => $conversationData ?? '',
            ];
        }

        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'paymentId' => $paymentId,
            'paidPrice' => Currency::toDecimal($paidAmount),
            'basketId' => $conversationId,
            'currency' => PaymentFormRequest::requireCurrency($currency)->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemRefund(
        string $locale,
        string $conversationId,
        string $paymentTransactionId,
        int $amount,
        string $currency,
        string $ip,
    ): array {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'paymentTransactionId' => $paymentTransactionId,
            'price' => Currency::toDecimal($amount),
            'currency' => PaymentFormRequest::requireCurrency($currency)->value,
            'ip' => $ip,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function binCheck(string $locale, string $conversationId, string $binNumber): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'binNumber' => $binNumber,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function installment(string $locale, string $conversationId, int $amount, string $binNumber): array
    {
        return [
            'locale' => $locale,
            'conversationId' => $conversationId,
            'price' => Currency::toDecimal($amount),
            'binNumber' => $binNumber,
        ];
    }
}
