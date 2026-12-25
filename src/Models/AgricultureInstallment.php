<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class AgricultureInstallment
{
    public function __construct(
        public readonly string $date,
        public readonly int $amount,
    ) {
    }
}
