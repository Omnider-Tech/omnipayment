<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\CardVerificationResponse as CardVerificationResponseModel;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class CardVerificationResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromVpos(array $raw): CardVerificationResponseModel
    {
        $raw = self::withoutPan($raw);
        $amount = $raw['CurrencyAmount'] ?? null;
        $currency = $raw['CurrencyCode'] ?? null;

        return new CardVerificationResponseModel(
            success: (($raw['ResultCode'] ?? '') === '0000'),
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            authCode: self::stringOrNull($raw['AuthCode'] ?? null),
            rrn: self::stringOrNull($raw['Rrn'] ?? null),
            amount: is_array($amount) || $amount === null || $amount === ''
                ? null
                : Currency::toMinor((string) $amount),
            currency: is_array($currency) || $currency === null || $currency === ''
                ? null
                : VakifbankCurrency::alpha((string) $currency),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function withoutPan(array $raw): array
    {
        unset($raw['Pan'], $raw['Cvv'], $raw['CVV']);

        return $raw;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
