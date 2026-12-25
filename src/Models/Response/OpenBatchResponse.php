<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class OpenBatchResponse
{
    /**
     * @param list<SettlementTotal> $totals
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly ?string $terminalId,
        public readonly ?string $batchNo,
        public readonly int $totalCount,
        public readonly array $totals,
        public readonly array $raw = [],
    ) {
    }
}
