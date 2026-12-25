<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Support;

final class TokenFlexJson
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
    public static function data(array $raw): array
    {
        $data = self::get($raw, 'Data');

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<mixed>
     */
    public static function dataList(array $raw): array
    {
        $data = self::get($raw, 'Data');
        if (!is_array($data)) {
            return [];
        }

        return array_is_list($data) ? $data : [$data];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function oasSucceeded(array $raw): bool
    {
        return (int) self::get($raw, 'Status') === 1;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function salesSucceeded(array $raw): bool
    {
        $data = self::data($raw);

        return self::oasSucceeded($raw) && self::flag($data['IsSuccess'] ?? false);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function code(array $raw): ?string
    {
        $data = self::data($raw);
        $dataCode = $data['ErrorCode'] ?? null;
        if ($dataCode !== null && $dataCode !== '' && !is_array($dataCode)) {
            return trim((string) $dataCode);
        }

        $code = self::get($raw, 'Code');
        if ($code === null || $code === '' || is_array($code)) {
            return null;
        }

        return trim((string) $code);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        $data = self::data($raw);
        foreach ([$data['Description'] ?? null, self::get($raw, 'Message'), self::get($raw, 'Description')] as $value) {
            $text = self::stringOrNull($value);
            if ($text !== null) {
                return $text;
            }
        }

        return null;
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

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['Password', 'password', 'OtpCode', 'SalesMediaData', 'Username', 'userName', 'CardNo', 'BarcodeData', 'token'] as $secret) {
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
