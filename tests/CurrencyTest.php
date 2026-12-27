<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\Currency;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    public function testMapsTryAndFormatsMinorUnits(): void
    {
        $this->assertSame('949', Currency::numeric('TRY'));
        $this->assertSame('840', Currency::numeric('usd'));
        $this->assertSame('10.50', Currency::toDecimal(1050));
        $this->assertSame('109', Currency::toMinorHashAmount('1.09'));
    }

    public function testMapsSupportedAlphaAndNumericCodes(): void
    {
        $this->assertSame('978', Currency::numeric('EUR'));
        $this->assertSame('826', Currency::numeric('gbp'));
        $this->assertSame('392', Currency::numeric('JPY'));
        $this->assertSame('949', Currency::numeric('949'));
        $this->assertSame('TRY', Currency::alpha('try'));
        $this->assertSame('USD', Currency::alpha('840'));
        $this->assertSame('EUR', Currency::alpha('978'));
        $this->assertSame('GBP', Currency::alpha('826'));
        $this->assertSame('JPY', Currency::alpha('392'));
    }

    public function testRejectsUnsupportedCurrency(): void
    {
        $this->expectException(GatewayException::class);
        Currency::numeric('ABC');
    }

    public function testRejectsUnsupportedAlphaLookup(): void
    {
        $this->expectException(GatewayException::class);
        Currency::alpha('XYZ');
    }

    public function testConvertsMinorUnitsIncludingZeroAndNegative(): void
    {
        $this->assertSame('0.00', Currency::toDecimal(0));
        $this->assertSame('-1.00', Currency::toDecimal(-100));
        $this->assertSame('0.01', Currency::toDecimal(1));
        $this->assertSame(1050, Currency::toMinor('10.50'));
        $this->assertSame(109, Currency::toMinor('1.09'));
        $this->assertSame(0, Currency::toMinor('0'));
        $this->assertSame(-100, Currency::toMinor('-1.00'));
        $this->assertSame('1050', Currency::toMinorHashAmount('10.50'));
        $this->assertSame('000', Currency::toMinorHashAmount('0'));
    }

    public function testJpyUsesTheSameTwoDecimalMinorUnitConversion(): void
    {
        $this->assertSame('392', Currency::numeric('JPY'));
        $this->assertSame('10.50', Currency::toDecimal(1050));
        $this->assertSame(1050, Currency::toMinor('10.50'));
    }
}
