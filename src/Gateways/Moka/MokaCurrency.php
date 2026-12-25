<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Moka;

enum MokaCurrency: string
{
    case TRY = 'TL';
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';

    public static function tryFromRequest(?string $currency): ?self
    {
        $code = strtoupper(trim((string) $currency));
        if ($code === '' || $code === 'TL' || $code === 'TRY') {
            return self::TRY;
        }

        return self::tryFrom($code);
    }
}
