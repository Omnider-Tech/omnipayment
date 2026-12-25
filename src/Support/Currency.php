<?php

declare(strict_types=1);

namespace OmniPayment\Support;

use OmniPayment\Exceptions\GatewayException;

final class Currency
{
    /** @var array<string, string> */
    private const NUMERIC = [
        'TRY' => '949',
        'USD' => '840',
        'EUR' => '978',
        'GBP' => '826',
        'JPY' => '392',
    ];

    public static function numeric(string $currency): string
    {
        $code = strtoupper($currency);

        if (preg_match('/^\d{3}$/', $code) === 1) {
            return $code;
        }

        if (!isset(self::NUMERIC[$code])) {
            throw new GatewayException("Unsupported currency [{$currency}].");
        }

        return self::NUMERIC[$code];
    }

    public static function alpha(string $currency): string
    {
        $code = strtoupper($currency);

        if (isset(self::NUMERIC[$code])) {
            return $code;
        }

        $flipped = array_flip(self::NUMERIC);

        if (!isset($flipped[$code])) {
            throw new GatewayException("Unsupported currency [{$currency}].");
        }

        return $flipped[$code];
    }

    public static function toDecimal(int $amountMinor): string
    {
        return number_format($amountMinor / 100, 2, '.', '');
    }

    public static function toMinor(string $decimalAmount): int
    {
        return (int) round(((float) $decimalAmount) * 100);
    }

    public static function toMinorHashAmount(string $decimalAmount): string
    {
        return str_replace('.', '', number_format((float) $decimalAmount, 2, '.', ''));
    }
}
