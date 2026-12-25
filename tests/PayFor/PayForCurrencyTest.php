<?php

declare(strict_types=1);

namespace OmniPayment\Tests\PayFor;

use OmniPayment\Gateways\PayFor\PayForCurrency;
use PHPUnit\Framework\TestCase;

final class PayForCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesAndTlAlias(): void
    {
        $this->assertSame(PayForCurrency::Try, PayForCurrency::tryFromRequest('try'));
        $this->assertSame(PayForCurrency::Try, PayForCurrency::tryFromRequest('TL'));
        $this->assertSame('949', PayForCurrency::Try->numeric());
        $this->assertSame('840', PayForCurrency::Usd->numeric());
        $this->assertSame('978', PayForCurrency::Eur->numeric());
        $this->assertSame('826', PayForCurrency::Gbp->numeric());
        $this->assertSame('392', PayForCurrency::Jpy->numeric());
        $this->assertSame('643', PayForCurrency::Rub->numeric());
        $this->assertNull(PayForCurrency::tryFromRequest('CHF'));
    }
}
