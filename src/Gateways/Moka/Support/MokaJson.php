<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Moka\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Moka\MokaCurrency;
use OmniPayment\Support\Currency;

final class MokaJson
{
    public static function currency(string $currency): string
    {
        $parsed = MokaCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Moka currency [{$currency}] is not supported.");
        }

        return $parsed->value;
    }

    public static function amount(int $amountMinor): float
    {
        return (float) Currency::toDecimal($amountMinor);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new GatewayException('Moka returned invalid JSON.', ['body' => self::safeBody($raw)]);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function success(array $raw): bool
    {
        return strcasecmp(trim((string) ($raw['ResultCode'] ?? '')), 'Success') === 0;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function data(array $raw): array
    {
        $data = $raw['Data'] ?? null;

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function approved(array $raw): bool
    {
        if (!self::success($raw)) {
            return false;
        }
        $data = self::data($raw);

        return in_array($data['IsSuccessful'] ?? null, [true, 1, '1', 'true'], true);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        $data = self::data($raw);
        $text = trim((string) ($data['ResultMessage'] ?? $raw['ResultMessage'] ?? $raw['Exception'] ?? ''));
        if ($text === '') {
            $text = trim((string) ($raw['ResultCode'] ?? ''));
        }
        if ($text === '' || str_contains($text, '<') || mb_strlen($text) > 180) {
            return $text === '' ? null : mb_substr($text, 0, 180);
        }

        return $text;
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
     * @return array<string, mixed>
     */
    public static function paymentDetail(array $raw): array
    {
        $detail = self::data($raw)['PaymentDetail'] ?? null;

        return is_array($detail) ? $detail : [];
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    public static function transactions(array $raw): array
    {
        $list = self::data($raw)['PaymentTrxDetailList'] ?? [];
        if (!is_array($list)) {
            return [];
        }
        $rows = [];
        foreach ($list as $row) {
            if (is_array($row)) {
                $rows[] = self::sanitize($row);
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $detail
     */
    public static function paid(array $detail): bool
    {
        return (int) ($detail['PaymentStatus'] ?? 0) === 2 && (int) ($detail['TrxStatus'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $detail
     */
    public static function authorized(array $detail): bool
    {
        return (int) ($detail['PaymentStatus'] ?? 0) === 1 && (int) ($detail['TrxStatus'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $detail
     */
    public static function pending(array $detail): bool
    {
        return (int) ($detail['PaymentStatus'] ?? -1) === 0;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach ([
            'Password', 'CheckKey', 'CardNumber', 'CvcNumber', 'CardHolderFullName',
            'password', 'cardNumber', 'cvv', 'cvc',
        ] as $secret) {
            if (array_key_exists($secret, $raw)) {
                $raw[$secret] = '[redacted]';
            }
        }
        foreach (['Data', 'PaymentDealerAuthentication', 'PaymentDealerRequest', 'WebPosRequest', 'PaymentDetail'] as $nested) {
            if (isset($raw[$nested]) && is_array($raw[$nested])) {
                $raw[$nested] = self::sanitize($raw[$nested]);
            }
        }

        return $raw;
    }

    public static function safeBody(string $body): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? '');

        return mb_substr($text, 0, 240);
    }

    public static function isMokaUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = false;
        foreach (['mokaunited.com', 'refmokaunited.com', 'testmokaunited.com', 'moka.com', 'refmoka.com'] as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                $allowed = true;
                break;
            }
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_USER) === null
            && $allowed;
    }
}
