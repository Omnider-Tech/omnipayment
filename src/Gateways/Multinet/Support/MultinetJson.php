<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Support;

final class MultinetJson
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
     * @return array<string, mixed>
     */
    public static function result(array $raw): array
    {
        $result = self::get($raw, 'Result');
        if (!is_array($result)) {
            $result = self::get($raw, 'IAuthenticationResult');
        }

        return is_array($result) ? $result : [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function resultCode(array $raw): string
    {
        $code = self::get($raw, 'ResultCode');
        if ($code === null || $code === '' || is_array($code)) {
            return '';
        }

        return trim((string) $code);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function resultMessage(array $raw): ?string
    {
        return self::stringOrNull(self::get($raw, 'ResultMessage'));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function succeeded(array $raw): bool
    {
        return self::resultCode($raw) === '0';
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
}
