<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Iyzico;

use OmniPayment\Gateways\Iyzico\IyzicoCurrency;
use PHPUnit\Framework\TestCase;

final class IyzicoCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesAndTlAlias(): void
    {
        $this->assertSame(IyzicoCurrency::Try, IyzicoCurrency::tryFromRequest('try'));
        $this->assertSame(IyzicoCurrency::Try, IyzicoCurrency::tryFromRequest('TL'));
        $this->assertSame('TRY', IyzicoCurrency::Try->value);
        $this->assertSame('USD', IyzicoCurrency::Usd->value);
        $this->assertSame('EUR', IyzicoCurrency::Eur->value);
        $this->assertSame('GBP', IyzicoCurrency::Gbp->value);
        $this->assertSame('CHF', IyzicoCurrency::Chf->value);
        $this->assertSame('NOK', IyzicoCurrency::Nok->value);
        $this->assertSame('RUB', IyzicoCurrency::Rub->value);
        $this->assertNull(IyzicoCurrency::tryFromRequest('JPY'));
    }
}
