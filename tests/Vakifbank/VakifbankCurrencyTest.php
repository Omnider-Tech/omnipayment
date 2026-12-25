<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Vakifbank;

use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use PHPUnit\Framework\TestCase;

final class VakifbankCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(VakifbankCurrency::Try, VakifbankCurrency::tryFromRequest('try'));
        $this->assertSame(VakifbankCurrency::Try, VakifbankCurrency::tryFromRequest('TL'));
        $this->assertSame(VakifbankCurrency::Try, VakifbankCurrency::tryFromRequest(''));
        $this->assertSame('949', VakifbankCurrency::Try->numeric());
        $this->assertSame('840', VakifbankCurrency::Usd->numeric());
        $this->assertSame('978', VakifbankCurrency::Eur->numeric());
        $this->assertSame('826', VakifbankCurrency::Gbp->numeric());
        $this->assertSame('392', VakifbankCurrency::Jpy->numeric());
        $this->assertSame('949', VakifbankCurrency::numericCode('949'));
        $this->assertSame('TRY', VakifbankCurrency::alpha('949'));
        $this->assertNull(VakifbankCurrency::tryFromRequest('RUB'));
        $this->assertNull(VakifbankCurrency::tryFromRequest('CHF'));
    }
}
