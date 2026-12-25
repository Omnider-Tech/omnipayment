<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Param;

enum ParamCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === 'TL' || $code === 'TRL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public function code(): string
    {
        return match ($this) {
            self::Try => '1000',
            self::Usd => '1001',
            self::Eur => '1002',
            self::Gbp => '1003',
        };
    }
}
