<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class ReversalRequest
{
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly ?string $clientIp = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $orderId = null,
    ) {
    }
}
