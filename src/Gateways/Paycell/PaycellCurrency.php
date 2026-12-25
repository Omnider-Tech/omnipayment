<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paycell;

enum PaycellCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === '' || $code === 'TL' || $code === '99') {
            return self::Try;
        }

        return self::tryFrom($code);
    }
}
