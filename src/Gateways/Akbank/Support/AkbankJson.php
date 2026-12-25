<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Support;

use OmniPayment\Support\Currency;

final class AkbankJson
{
    public const SUCCESS = 'VPS-0000';

    /** @var list<string> */
    public const SALE_CODES = ['1000', '3000'];

    /** @var list<string> */
    public const NOT_FOUND_CODES = ['VPS-1005', 'VPS-1007'];

    /**
     * @param array<string, mixed> $payload
     */
    public static function encode(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $raw): ?array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isReadable(array $raw): bool
    {
        return self::stringOrNull($raw['responseCode'] ?? null) !== null;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        if (!self::isReadable($raw) || (string) $raw['responseCode'] !== self::SUCCESS) {
            return false;
        }

        $host = self::stringOrNull($raw['hostResponseCode'] ?? null) ?? '';

        return $host === '' || $host === '00';
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function resultCode(array $raw): ?string
    {
        $host = self::stringOrNull($raw['hostResponseCode'] ?? null);
        if ($host !== null) {
            return $host;
        }

        return self::stringOrNull($raw['responseCode'] ?? null);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function resultDetail(array $raw): ?string
    {
        $message = self::stringOrNull($raw['hostMessage'] ?? null)
            ?? self::stringOrNull($raw['responseMessage'] ?? null);
        if ($message === null) {
            return null;
        }

        $clean = preg_replace('/^VPS-\d+\s*-\s*/', '', $message);

        return is_string($clean) && $clean !== '' ? $clean : $message;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function rrn(array $raw): ?string
    {
        $transaction = is_array($raw['transaction'] ?? null) ? $raw['transaction'] : [];
        $rrn = self::stringOrNull($transaction['rrn'] ?? $raw['rrn'] ?? null);
        if ($rrn === null || $rrn === '0') {
            return null;
        }

        return $rrn;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function authCode(array $raw): ?string
    {
        $transaction = is_array($raw['transaction'] ?? null) ? $raw['transaction'] : [];

        return self::stringOrNull($transaction['authCode'] ?? $raw['authCode'] ?? null);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function orderId(array $raw): ?string
    {
        $order = is_array($raw['order'] ?? null) ? $raw['order'] : [];

        return self::stringOrNull($order['orderId'] ?? $raw['orderId'] ?? null);
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount)) {
            return null;
        }

        if (is_int($amount)) {
            return Currency::toMinor(number_format($amount, 2, '.', ''));
        }

        if (is_float($amount)) {
            return Currency::toMinor(number_format($amount, 2, '.', ''));
        }

        $text = trim((string) $amount);
        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        return Currency::toMinor($text);
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function pick(array $payload, string $key): ?string
    {
        if (array_key_exists($key, $payload)) {
            return self::stringOrNull($payload[$key]) ?? (isset($payload[$key]) && $payload[$key] === '' ? '' : null);
        }

        $wanted = strtolower($key);
        foreach ($payload as $name => $value) {
            if (strtolower((string) $name) === $wanted) {
                if ($value === null || is_array($value)) {
                    return null;
                }

                return (string) $value;
            }
        }

        return null;
    }
}
