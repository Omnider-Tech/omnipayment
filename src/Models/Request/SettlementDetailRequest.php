<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class SettlementDetailRequest
{
    public function __construct(
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly int $pageIndex = 1,
        public readonly int $pageSize = 50,
    ) {
    }
}
