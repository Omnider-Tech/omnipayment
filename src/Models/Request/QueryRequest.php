<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class QueryRequest
{
    public function __construct(
        public readonly string $transactionId = '',
        public readonly ?string $startDate = null,
        public readonly ?string $endDate = null,
        public readonly ?string $orderId = null,
        public readonly ?string $authCode = null,
        public readonly ?int $amount = null,
    ) {
    }
}
