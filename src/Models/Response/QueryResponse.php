<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class QueryResponse
{
    /**
     * @param list<array<string, mixed>> $transactions
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $transactions,
        public readonly array $raw = [],
        public readonly bool $pending = false,
        public readonly ?string $status = null,
    ) {
    }
}
