<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Support;

use OmniPayment\Support\Currency;

final class InterPosResponse
{
    /**
     * @return array<string, string>|null
     */
    public static function decode(string $body): ?array
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return null;
        }

        if ($trimmed[0] === '{' || $trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return self::stringify($decoded);
            }
        }

        $parts = preg_split('/;;;|;;/', $trimmed);
        if ($parts === false || $parts === []) {
            return null;
        }

        $result = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $pair = explode('=', $part, 2);
            if (count($pair) !== 2) {
                return null;
            }
            $result[$pair[0]] = $pair[1];
        }

        return $result === [] ? null : $result;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    public static function stringify(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $result[$key] = (string) $value;
            }
        }

        return $result;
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

        foreach ($payload as $name => $value) {
            if (!is_string($name) || strcasecmp($name, $key) !== 0) {
                continue;
            }
            if (!is_scalar($value) && $value !== null) {
                return null;
            }
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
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
     */
    public static function isSuccessful(array $raw): bool
    {
        return self::pick($raw, 'ProcReturnCode') === '00';
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        if (!is_scalar($amount)) {
            return null;
        }

        $normalized = str_replace(',', '.', trim((string) $amount));
        if ($normalized === '' || !is_numeric($normalized)) {
            return null;
        }

        return Currency::toMinor($normalized);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        $redact = [
            'Pan',
            'PAN',
            'Cvv2',
            'CVV2',
            'Cvv',
            'UserPass',
            'MerchantPass',
            'Hash',
            'HASH',
            'MD',
            'PayerAuthenticationCode',
            'PayerTxnId',
        ];

        foreach ($redact as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] !== null && $raw[$key] !== '') {
                $raw[$key] = '[redacted]';
            }
        }

        return $raw;
    }
}
