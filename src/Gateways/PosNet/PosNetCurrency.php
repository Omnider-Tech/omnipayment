<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNet;

enum PosNetCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Jpy = 'JPY';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public function bankCode(): string
    {
        return match ($this) {
            self::Try => 'TL',
            self::Usd => 'US',
            self::Eur => 'EU',
            self::Gbp => 'GB',
            self::Jpy => 'JP',
        };
    }
}
