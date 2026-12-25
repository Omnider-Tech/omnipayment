<?php

declare(strict_types=1);

namespace OmniPayment\Support;

use OmniPayment\Exceptions\GatewayException;

final class Installment
{
    public static function assert(int $installment, string $context = 'payment'): void
    {
        if ($installment < 1) {
            throw new GatewayException("Vakıfbank {$context} installment must be at least 1.");
        }
    }

    public static function assertVft(int $installment): void
    {
        self::assert($installment, 'VFT');

        if ($installment < 2) {
            throw new GatewayException('Vakıfbank VFT requires installment of 2 or more.');
        }
    }

    public static function fromBank(mixed $value, int $fallback = 1): int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return $fallback;
        }

        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
        if ($digits === '') {
            return $fallback;
        }

        $installment = (int) $digits;

        return $installment > 0 ? $installment : $fallback;
    }
}
