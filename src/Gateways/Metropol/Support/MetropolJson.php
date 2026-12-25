<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Metropol\Support;

final class MetropolJson
{
    /**
     * @param array<string, mixed> $data
     */
    public static function get(array $data, string $key): mixed
    {
        if (array_key_exists($key, $data)) {
            return $data[$key];
        }

        foreach ($data as $name => $value) {
            if (strcasecmp((string) $name, $key) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function succeeded(array $raw): bool
    {
        $success = self::get($raw, 'success');
        if ($success !== null && !self::flag($success) && self::code($raw) !== 0) {
            return false;
        }

        return self::code($raw) === 0;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function tokenSucceeded(array $raw): bool
    {
        $token = self::token($raw);

        return $token !== null && (self::flag(self::get($raw, 'success')) || self::code($raw) === 0);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function token(array $raw): ?string
    {
        $data = self::get($raw, 'data');
        if (is_array($data)) {
            $token = self::stringOrNull(self::get($data, 'token'));
            if ($token !== null) {
                return $token;
            }
        }

        return self::stringOrNull(self::get($raw, 'token'));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function expiration(array $raw): ?string
    {
        $data = self::get($raw, 'data');
        if (is_array($data)) {
            return self::stringOrNull(self::get($data, 'expiration'));
        }

        return self::stringOrNull(self::get($raw, 'expiration'));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function code(array $raw): int
    {
        $code = self::get($raw, 'ResponseCode');
        if ($code === null || $code === '') {
            $code = self::get($raw, 'responseCode');
        }

        return is_numeric($code) ? (int) $code : -1;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        return self::stringOrNull(self::get($raw, 'ResponseMessage'))
            ?? self::stringOrNull(self::get($raw, 'responseMessage'))
            ?? self::stringOrNull(self::get($raw, 'ErrorMessage'));
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }

    public static function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes'], true);
    }

    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function maskCard(string $card): string
    {
        $digits = self::digits($card);
        $length = strlen($digits);
        if ($length < 10) {
            return str_repeat('*', $length);
        }

        return substr($digits, 0, 6) . str_repeat('*', $length - 10) . substr($digits, -4);
    }

    public static function toMajor(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function toMinor(mixed $major): ?int
    {
        if ($major === null || $major === '' || !is_numeric($major)) {
            return null;
        }

        return (int) round(((float) $major) * 100);
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    public static function wallets(array $raw): array
    {
        $wallets = self::get($raw, 'Wallets');
        if (!is_array($wallets)) {
            return [];
        }

        $list = [];
        foreach ($wallets as $wallet) {
            if (is_array($wallet)) {
                $list[] = $wallet;
            }
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['CardNo', 'cardNo', 'UserRefNo', 'Otp', 'otp', 'AccessKey', 'Password', 'password', 'token', 'SecureAccessData'] as $secret) {
            unset($raw[$secret]);
        }

        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = self::sanitize($value);
            }
        }

        return $raw;
    }
}
