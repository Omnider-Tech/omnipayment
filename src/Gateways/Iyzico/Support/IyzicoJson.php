<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Support;

use OmniPayment\Support\Currency;

final class IyzicoJson
{
    /** @var list<string> */
    public const CURRENCIES = ['TRY', 'USD', 'EUR', 'GBP'];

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

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    public static function amountToMinor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        if (is_float($value) || (is_string($value) && is_numeric($value))) {
            return Currency::toMinor((string) $value);
        }

        return null;
    }

    public static function formatPrice(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $string = is_int($value) || is_float($value) ? (string) $value : trim((string) $value);
        if (str_contains($string, '.')) {
            $string = rtrim(rtrim($string, '0'), '.');
        }

        return $string;
    }

    public static function isApiSuccess(array $raw): bool
    {
        return strtolower((string) ($raw['status'] ?? '')) === 'success';
    }

    public static function htmlContent(mixed $content): string
    {
        $raw = trim((string) $content);
        if ($raw === '') {
            return '';
        }

        $decoded = base64_decode($raw, true);
        if (is_string($decoded) && str_contains($decoded, '<')) {
            return $decoded;
        }

        return $raw;
    }
}
