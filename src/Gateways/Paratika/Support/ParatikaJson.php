<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paratika\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Paratika\ParatikaCurrency;
use OmniPayment\Support\Currency;

final class ParatikaJson
{
    public static function currency(string $currency): string
    {
        $parsed = ParatikaCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Paratika currency [{$currency}] is not supported.");
        }

        return $parsed->value;
    }

    public static function amount(int $amountMinor): string
    {
        return Currency::toDecimal($amountMinor);
    }

    public static function amountMinor(mixed $amount): ?int
    {
        if (!is_numeric($amount)) {
            return null;
        }

        return Currency::toMinor((string) $amount);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new GatewayException('Paratika returned invalid JSON.', ['body' => $raw]);
        }

        return $decoded;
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

        $wanted = strtolower($key);
        foreach ($payload as $name => $value) {
            if (strtolower((string) $name) !== $wanted || is_array($value)) {
                continue;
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
    public static function approved(array $raw): bool
    {
        return self::pick($raw, 'responseCode') === '00';
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        return self::pick($raw, 'responseMsg') ?? self::pick($raw, 'errorMsg') ?? self::pick($raw, 'pgTranErrorText');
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
                if (in_array(strtolower((string) $key), ['cardpan', 'cardcvv', 'pan', 'cvv', 'merchantpassword', 'sdsha512'], true) && $value !== null && $value !== '') {
                    $data[$key] = '[redacted]';
                }
            }

            return $data;
        };

        return $walk($raw);
    }
}
