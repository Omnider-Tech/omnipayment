<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayTr\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\PayTr\PayTrCurrency;
use OmniPayment\Support\Currency;

final class PayTrJson
{
    public static function currency(string $currency): string
    {
        $parsed = PayTrCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("PayTR currency [{$currency}] is not supported.");
        }

        return $parsed->api();
    }

    public static function installment(int $installment): string
    {
        return $installment > 1 ? (string) $installment : '0';
    }

    /**
     * iFrame sepeti: base64(json([[name, price, count]])).
     *
     * @param list<array<string, mixed>>|null $items
     */
    public static function basket(?array $items, string $orderId, int $amount): string
    {
        return base64_encode(json_encode(self::basketRows($items, $orderId, $amount), JSON_THROW_ON_ERROR));
    }

    /**
     * Direkt API / BKM sepeti: htmlentities(json_encode(...)).
     *
     * @param list<array<string, mixed>>|null $items
     */
    public static function directBasket(?array $items, string $orderId, int $amount): string
    {
        return htmlentities(json_encode(self::basketRows($items, $orderId, $amount), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $raw): array
    {
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function decodeObject(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new GatewayException('PayTR returned invalid JSON.', ['body' => $raw]);
        }

        $trimmed = trim($raw);
        if (array_is_list($decoded) && !($decoded === [] && str_starts_with($trimmed, '{'))) {
            throw new GatewayException('PayTR returned invalid JSON.', ['body' => $raw]);
        }

        return $decoded;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount) || !is_numeric($amount)) {
            return null;
        }

        $text = str_replace(',', '.', trim((string) $amount));
        if (str_contains($text, '.')) {
            return Currency::toMinor($text);
        }

        return (int) $text;
    }

    /**
     * @param list<array<string, mixed>>|null $items
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private static function basketRows(?array $items, string $orderId, int $amount): array
    {
        $basket = [];
        if (is_array($items) && $items !== []) {
            foreach ($items as $item) {
                $price = $item['price'] ?? $item['amount'] ?? 0;
                $basket[] = [
                    (string) ($item['name'] ?? $orderId),
                    is_int($price) ? Currency::toDecimal($price) : (string) $price,
                    (int) ($item['item_count'] ?? $item['quantity'] ?? 1),
                ];
            }
        } else {
            $basket[] = [$orderId, Currency::toDecimal($amount), 1];
        }

        return $basket;
    }
}
