<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Kuveyt;

use OmniPayment\Gateways\Kuveyt\KuveytCurrency;
use PHPUnit\Framework\TestCase;

final class KuveytCurrencyTest extends TestCase
{
    public function testMapsSupportedCodesTlAliasAndEmptyDefault(): void
    {
        $this->assertSame(KuveytCurrency::Try, KuveytCurrency::tryFromRequest('try'));
        $this->assertSame(KuveytCurrency::Try, KuveytCurrency::tryFromRequest('TL'));
        $this->assertSame(KuveytCurrency::Try, KuveytCurrency::tryFromRequest(''));
        $this->assertSame('0949', KuveytCurrency::Try->numeric());
        $this->assertSame('0840', KuveytCurrency::Usd->numeric());
        $this->assertSame('0978', KuveytCurrency::Eur->numeric());
        $this->assertNull(KuveytCurrency::tryFromRequest('GBP'));
        $this->assertNull(KuveytCurrency::tryFromRequest('CHF'));
    }
}
