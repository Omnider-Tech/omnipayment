<?php

declare(strict_types=1);

namespace OmniPayment\Tests\VakifKatilim;

use OmniPayment\Gateways\VakifKatilim\VakifKatilimCurrency;
use PHPUnit\Framework\TestCase;

final class VakifKatilimCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(VakifKatilimCurrency::Try, VakifKatilimCurrency::tryFromRequest('try'));
        $this->assertSame(VakifKatilimCurrency::Try, VakifKatilimCurrency::tryFromRequest('TL'));
        $this->assertSame(VakifKatilimCurrency::Try, VakifKatilimCurrency::tryFromRequest(''));
        $this->assertSame('0949', VakifKatilimCurrency::Try->numeric());
        $this->assertSame('0840', VakifKatilimCurrency::Usd->numeric());
        $this->assertSame('0978', VakifKatilimCurrency::Eur->numeric());
        $this->assertSame('0826', VakifKatilimCurrency::Gbp->numeric());
        $this->assertSame('0392', VakifKatilimCurrency::Jpy->numeric());
        $this->assertSame('0810', VakifKatilimCurrency::Rub->numeric());
        $this->assertNull(VakifKatilimCurrency::tryFromRequest('CHF'));
    }
}
