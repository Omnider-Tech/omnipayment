<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class CaptureRequest
{
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly int $amount,
        public readonly string $currency = 'TRY',
        public readonly ?string $clientIp = null,
        public readonly ?string $transactionId = null,
    ) {
    }
}
