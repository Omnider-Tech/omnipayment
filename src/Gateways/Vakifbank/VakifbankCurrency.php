<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank;

use OmniPayment\Exceptions\GatewayException;

enum VakifbankCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Jpy = 'JPY';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === '' || $code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public static function require(string $currency): self
    {
        $parsed = self::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Vakıfbank currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    public static function numericCode(string $currency): string
    {
        $parsed = self::tryFromRequest($currency);
        if ($parsed !== null) {
            return $parsed->numeric();
        }

        $normalized = trim($currency);
        foreach (self::cases() as $case) {
            if ($case->numeric() === $normalized) {
                return $normalized;
            }
        }

        throw new GatewayException("Vakıfbank currency [{$currency}] is not supported.");
    }

    public function numeric(): string
    {
        return match ($this) {
            self::Try => '949',
            self::Usd => '840',
            self::Eur => '978',
            self::Gbp => '826',
            self::Jpy => '392',
        };
    }

    public static function alpha(string $code): string
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '0' || $normalized === '') {
            return self::Try->value;
        }

        $fromRequest = self::tryFromRequest($normalized);
        if ($fromRequest !== null && preg_match('/^\d+$/', $normalized) !== 1) {
            return $fromRequest->value;
        }

        foreach (self::cases() as $case) {
            if ($case->numeric() === $normalized) {
                return $case->value;
            }
        }

        throw new GatewayException("Unsupported currency [{$code}].");
    }
}
