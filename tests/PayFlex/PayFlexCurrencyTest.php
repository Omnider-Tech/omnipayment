<?php

declare(strict_types=1);

namespace OmniPayment\Tests\PayFlex;

use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use PHPUnit\Framework\TestCase;

final class PayFlexCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(PayFlexCurrency::Try, PayFlexCurrency::tryFromRequest('try'));
        $this->assertSame(PayFlexCurrency::Try, PayFlexCurrency::tryFromRequest('TL'));
        $this->assertSame(PayFlexCurrency::Try, PayFlexCurrency::tryFromRequest(''));
        $this->assertSame('949', PayFlexCurrency::Try->numeric());
        $this->assertSame('840', PayFlexCurrency::Usd->numeric());
        $this->assertSame('978', PayFlexCurrency::Eur->numeric());
        $this->assertSame('826', PayFlexCurrency::Gbp->numeric());
        $this->assertSame('392', PayFlexCurrency::Jpy->numeric());
        $this->assertSame('949', PayFlexCurrency::numericCode('949'));
        $this->assertSame('TRY', PayFlexCurrency::alpha('949'));
        $this->assertNull(PayFlexCurrency::tryFromRequest('RUB'));
        $this->assertNull(PayFlexCurrency::tryFromRequest('CHF'));
    }
}
