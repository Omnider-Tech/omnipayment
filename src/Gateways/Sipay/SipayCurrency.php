<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Sipay;

enum SipayCurrency: string
{
    case TRY = 'TRY';
    case USD = 'USD';
    case EUR = 'EUR';

    public static function tryFromRequest(?string $currency): ?self
    {
        $code = strtoupper(trim((string) $currency));
        if ($code === '' || $code === 'TL') {
            return self::TRY;
        }

        return self::tryFrom($code);
    }
}
