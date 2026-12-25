<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class RecurringQueryResponse
{
    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly ?string $batchOrderId,
        public readonly int $totalAmount,
        public readonly array $items,
        public readonly array $raw = [],
    ) {
    }
}
