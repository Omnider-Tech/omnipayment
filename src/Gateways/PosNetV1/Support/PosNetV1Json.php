<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNetV1\Support;

final class PosNetV1Json
{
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
     */
    public static function responseCode(array $raw): ?string
    {
        $service = $raw['ServiceResponseData'] ?? null;
        if (is_array($service)) {
            return self::stringOrNull($service['ResponseCode'] ?? null);
        }

        return self::pick($raw, 'ResponseCode');
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function responseText(array $raw): ?string
    {
        $service = $raw['ServiceResponseData'] ?? null;
        if (is_array($service)) {
            return self::stringOrNull($service['ResponseDescription'] ?? null);
        }

        return self::pick($raw, 'ResponseDescription');
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        $code = self::responseCode($raw);

        return $code === '00' || $code === '0000';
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
                if (in_array((string) $key, ['CardNo', 'Cvc2', 'Cvv', 'MAC', 'Mac', 'CAVV', 'MD'], true) && $value !== null && $value !== '') {
                    $data[$key] = '[redacted]';
                }
            }

            return $data;
        };

        return $walk($raw);
    }
}
