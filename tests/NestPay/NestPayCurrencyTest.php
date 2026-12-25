<?php

declare(strict_types=1);

namespace OmniPayment\Tests\NestPay;

use OmniPayment\Gateways\NestPay\NestPayCurrency;
use PHPUnit\Framework\TestCase;

final class NestPayCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(NestPayCurrency::Try, NestPayCurrency::tryFromRequest('try'));
        $this->assertSame(NestPayCurrency::Try, NestPayCurrency::tryFromRequest('TL'));
        $this->assertSame(NestPayCurrency::Try, NestPayCurrency::tryFromRequest(''));
        $this->assertSame('949', NestPayCurrency::Try->numeric());
        $this->assertSame('840', NestPayCurrency::Usd->numeric());
        $this->assertSame('978', NestPayCurrency::Eur->numeric());
        $this->assertSame('826', NestPayCurrency::Gbp->numeric());
        $this->assertSame('392', NestPayCurrency::Jpy->numeric());
        $this->assertSame('643', NestPayCurrency::Rub->numeric());
        $this->assertNull(NestPayCurrency::tryFromRequest('CHF'));
    }
}
