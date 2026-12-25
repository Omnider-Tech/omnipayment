<?php

declare(strict_types=1);

namespace OmniPayment\Tests;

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
}
