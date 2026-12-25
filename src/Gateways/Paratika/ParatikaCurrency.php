<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paratika;

enum ParatikaCurrency: string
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
}
