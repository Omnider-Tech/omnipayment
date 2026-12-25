<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class QueryDetailedResponse
{
    /**
     * @param list<array{referenceNumber: ?string, amount: ?int, transactionDate: ?string}> $refunds
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly ?string $orderId,
        public readonly ?string $status,
        public readonly ?int $transactionAmount,
        public readonly ?int $refundTransactionAmount,
        public readonly ?int $netTransactionAmount,
        public readonly array $refunds,
        public readonly array $raw = [],
        public readonly bool $pending = false,
    ) {
    }
}
