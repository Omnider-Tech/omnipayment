<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor;

enum PayForCurrency: string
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
        if ($code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public function numeric(): string
    {
        return match ($this) {
            self::Try => '949',
            self::Usd => '840',
            self::Eur => '978',
            self::Gbp => '826',
            self::Jpy => '392',
            self::Rub => '643',
        };
    }
}
