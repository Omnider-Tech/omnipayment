<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim;

enum VakifKatilimCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Jpy = 'JPY';
    case Rub = 'RUB';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === '' || $code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public function numeric(): string
    {
        return match ($this) {
            self::Try => '0949',
            self::Usd => '0840',
            self::Eur => '0978',
            self::Gbp => '0826',
            self::Jpy => '0392',
            self::Rub => '0810',
        };
    }
}
