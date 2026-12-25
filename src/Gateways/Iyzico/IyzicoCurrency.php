<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico;

enum IyzicoCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Chf = 'CHF';
    case Nok = 'NOK';
    case Rub = 'RUB';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }
}
