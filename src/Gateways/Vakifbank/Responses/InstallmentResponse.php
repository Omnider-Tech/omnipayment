<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Installment;

final class InstallmentResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromVftSearch(array $raw, int $fallbackInstallment, int $fallbackAmount, string $fallbackCurrency): InstallmentQueryResponse
    {
        $success = (($raw['ResultCode'] ?? '') === '0000');
        $currencyCode = self::stringOrNull($raw['CurrencyCode'] ?? null) ?? VakifbankCurrency::numericCode($fallbackCurrency);
        $amount = self::decimalToMinor($raw['CurrencyAmount'] ?? null) ?? $fallbackAmount;
        $vftAmount = self::decimalToMinor($raw['VftAmount'] ?? $raw['TLAmount'] ?? null);

        return new InstallmentQueryResponse(
            success: $success,
            installment: Installment::fromBank($raw['NumberOfInstallments'] ?? null, $fallbackInstallment),
            amount: $amount,
            vftAmount: $vftAmount,
            currency: VakifbankCurrency::alpha($currencyCode),
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    private static function decimalToMinor(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return Currency::toMinor((string) $value);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
