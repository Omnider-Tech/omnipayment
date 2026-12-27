<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Sipay\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Sipay\SipayCurrency;
use OmniPayment\Support\Currency;

final class SipayJson
{
    public static function currency(string $currency): string
    {
        $parsed = SipayCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Sipay currency [{$currency}] is not supported.");
        }

        return $parsed->value;
    }

    public static function amount(int $amountMinor): string
    {
        return Currency::toDecimal($amountMinor);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || (array_is_list($decoded) && !($decoded === [] && str_starts_with(trim($raw), '{')))) {
            throw new GatewayException('Sipay returned invalid JSON.', ['body' => $raw]);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function data(array $raw): array
    {
        $data = $raw['data'] ?? null;

        return is_array($data) ? $data : $raw;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function statusCode(array $raw): int
    {
        $data = self::data($raw);

        return (int) ($raw['status_code'] ?? $data['status_code'] ?? 0);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        $data = self::data($raw);
        $candidate = $raw['status_description'] ?? $data['status_description'] ?? $raw['success_message'] ?? $data['error'] ?? $raw['message'] ?? '';
        $text = is_scalar($candidate) ? trim((string) $candidate) : '';

        return $text === '' ? null : $text;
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
     * @param array<string, mixed> $raw
     */
    public static function paid(array $raw): bool
    {
        $data = self::data($raw);
        $paymentStatus = (string) ($data['payment_status'] ?? $raw['payment_status'] ?? '');
        $transactionStatus = strtolower((string) ($raw['transaction_status'] ?? $data['transaction_status'] ?? $data['status'] ?? ''));

        return $paymentStatus === '1'
            || in_array($transactionStatus, ['completed', 'success', 'successful'], true)
            || (self::statusCode($raw) === 100 && $paymentStatus !== '0' && $transactionStatus !== 'failed' && $transactionStatus !== 'pending');
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['cc_no', 'cvv', 'card_number', 'credit_card_no', 'app_secret', 'token'] as $secret) {
            if (array_key_exists($secret, $raw)) {
                $raw[$secret] = '[redacted]';
            }
        }
        if (isset($raw['data']) && is_array($raw['data'])) {
            $raw['data'] = self::sanitize($raw['data']);
        }

        return $raw;
    }
}
