<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class SettlementDetailResponse
{
    /**
     * @param list<array<string, mixed>> $transactions
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly int $pageIndex,
        public readonly int $pageSize,
        public readonly int $totalItemCount,
        public readonly array $transactions,
        public readonly array $raw = [],
    ) {
    }
}
