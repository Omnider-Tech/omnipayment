<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class RefundRequest
{
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly ?int $amount = null,
        public readonly string $currency = 'TRY',
        public readonly ?string $clientIp = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $orderId = null,
    ) {
    }
}
