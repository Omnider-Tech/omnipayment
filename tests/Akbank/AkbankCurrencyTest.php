<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Akbank;

use OmniPayment\Gateways\Akbank\AkbankCurrency;
use PHPUnit\Framework\TestCase;

final class AkbankCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesAndTlAlias(): void
    {
        $this->assertSame(AkbankCurrency::Try, AkbankCurrency::tryFromRequest('try'));
        $this->assertSame(AkbankCurrency::Try, AkbankCurrency::tryFromRequest('TL'));
        $this->assertSame('949', AkbankCurrency::Try->numeric());
        $this->assertSame('840', AkbankCurrency::Usd->numeric());
        $this->assertSame('978', AkbankCurrency::Eur->numeric());
        $this->assertSame('826', AkbankCurrency::Gbp->numeric());
        $this->assertSame('392', AkbankCurrency::Jpy->numeric());
        $this->assertSame(840, AkbankCurrency::Usd->numericInt());
        $this->assertNull(AkbankCurrency::tryFromRequest('CHF'));
    }
}
