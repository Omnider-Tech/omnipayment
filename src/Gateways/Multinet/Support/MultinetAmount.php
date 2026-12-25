<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Support;

final class MultinetAmount
{
    public static function format(int $minor): string
    {
        return (string) $minor . 'TRY';
    }

    public static function toMinor(?string $amount): ?int
    {
        if ($amount === null) {
            return null;
        }

        $value = strtoupper(trim($amount));
        if ($value === '') {
            return null;
        }

        if (str_ends_with($value, 'TRY')) {
            $value = substr($value, 0, -3);
        }

        $negative = str_starts_with($value, '-');
        $digits = ltrim($value, '+-');
        if ($digits === '' || !ctype_digit($digits)) {
            return null;
        }

        $minor = (int) $digits;

        return $negative ? -$minor : $minor;
    }
}
