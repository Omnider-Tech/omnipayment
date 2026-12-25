<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class SettlementTotal
{
    public function __construct(
        public readonly string $type,
        public readonly int $count,
        public readonly int $amount,
        public readonly string $currency,
    ) {
    }
}
