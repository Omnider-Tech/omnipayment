<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class SettlementRequest
{
    public function __construct(
        public readonly string $startDate,
        public readonly string $endDate,
    ) {
    }
}
