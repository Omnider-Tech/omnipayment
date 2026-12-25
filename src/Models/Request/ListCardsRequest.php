<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class ListCardsRequest
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly ?string $panCode = null,
        public readonly int $pageIndex = 1,
        public readonly int $pageSize = 50,
        public readonly bool $merchantPan = false,
    ) {
    }
}
