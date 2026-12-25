<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayTr;

enum PayTrCurrency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Rub = 'RUB';

    public static function tryFromRequest(string $currency): ?self
    {
        $code = strtoupper(trim($currency));
        if ($code === 'TL') {
            return self::Try;
        }

        return self::tryFrom($code);
    }

    public function api(): string
    {
        return $this === self::Try ? 'TL' : $this->value;
    }
}
