<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Tosla\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Tosla\ToslaCurrency;

final class ToslaJson
{
    public static function currency(string $currency): int
    {
        $parsed = ToslaCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Tosla currency [{$currency}] is not supported.");
        }

        return $parsed->numeric();
    }

    public static function installment(int $installment): int
    {
        return $installment > 1 ? $installment : 0;
    }

    public static function timeSpan(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Istanbul')))->format('YmdHis');
    }

    public static function rnd(): string
    {
        return bin2hex(random_bytes(12));
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    public static function expireApi(string $month, string $year): string
    {
        $yy = strlen(preg_replace('/\D+/', '', $year) ?? '') === 4 ? substr($year, -2) : str_pad($year, 2, '0', STR_PAD_LEFT);

        return str_pad((string) ((int) $month), 2, '0', STR_PAD_LEFT) . $yy;
    }

    public static function expireForm(string $month, string $year): string
    {
        $yy = strlen(preg_replace('/\D+/', '', $year) ?? '') === 4 ? substr($year, -2) : str_pad($year, 2, '0', STR_PAD_LEFT);

        return str_pad((string) ((int) $month), 2, '0', STR_PAD_LEFT) . '/' . $yy;
    }
}
