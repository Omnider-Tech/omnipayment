<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paycell\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Paycell\PaycellCurrency;

final class PaycellJson
{
    public static function currency(string $currency): string
    {
        $parsed = PaycellCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Paycell currency [{$currency}] is not supported.");
        }

        return $parsed->value;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function header(array $raw): array
    {
        $header = $raw['responseHeader'] ?? $raw['header'] ?? null;

        return is_array($header) ? $header : [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function responseCode(array $raw): ?string
    {
        $header = self::header($raw);
        $codeValue = $header['responseCode'] ?? $raw['responseCode'] ?? '';
        $code = is_scalar($codeValue) ? trim((string) $codeValue) : '';

        return $code === '' ? null : $code;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function responseText(array $raw): ?string
    {
        $header = self::header($raw);
        $textValue = $header['responseDescription'] ?? $raw['responseDescription'] ?? '';
        $text = is_scalar($textValue) ? trim((string) $textValue) : '';

        return $text === '' ? null : $text;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        return self::responseCode($raw) === '0';
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function pick(array $payload, string $key): ?string
    {
        if (array_key_exists($key, $payload) && (is_scalar($payload[$key]) || $payload[$key] === null)) {
            $value = trim((string) $payload[$key]);

            return $value === '' ? null : $value;
        }

        foreach ($payload as $value) {
            if (!is_array($value)) {
                continue;
            }
            $found = self::pick($value, $key);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if (!is_scalar($value) && $value !== null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        $walk = static function (array $data) use (&$walk): array {
            foreach ($data as $key => $value) {
                if (is_array($value)) {
                    $data[$key] = $walk($value);
                    continue;
                }
                if (in_array((string) $key, ['creditCardNo', 'cvcNo', 'cvcCode', 'hashData', 'applicationPwd', 'cardToken'], true) && $value !== null && $value !== '') {
                    $data[$key] = '[redacted]';
                }
            }

            return $data;
        };

        return $walk($raw);
    }
}
