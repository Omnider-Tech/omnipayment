<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNetV1;

use OmniPayment\Gateways\PosNet\PosNetCurrency;

enum PosNetV1Currency: string
{
    case Try = 'TRY';
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Jpy = 'JPY';

    public static function tryFromRequest(string $currency): ?self
    {
        $parsed = PosNetCurrency::tryFromRequest($currency);

        return $parsed === null ? null : self::from($parsed->value);
    }

    public function bankCode(): string
    {
        return PosNetCurrency::from($this->value)->bankCode();
    }
}
