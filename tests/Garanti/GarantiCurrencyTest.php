<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Garanti;

use OmniPayment\Gateways\Garanti\GarantiCurrency;
use PHPUnit\Framework\TestCase;

final class GarantiCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(GarantiCurrency::Try, GarantiCurrency::tryFromRequest('try'));
        $this->assertSame(GarantiCurrency::Try, GarantiCurrency::tryFromRequest('TL'));
        $this->assertSame(GarantiCurrency::Try, GarantiCurrency::tryFromRequest(''));
        $this->assertSame('949', GarantiCurrency::Try->numeric());
        $this->assertSame('840', GarantiCurrency::Usd->numeric());
        $this->assertSame('978', GarantiCurrency::Eur->numeric());
        $this->assertSame('826', GarantiCurrency::Gbp->numeric());
        $this->assertSame('392', GarantiCurrency::Jpy->numeric());
        $this->assertSame('810', GarantiCurrency::Rub->numeric());
        $this->assertNull(GarantiCurrency::tryFromRequest('CHF'));
    }
}
