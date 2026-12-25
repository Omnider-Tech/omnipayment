<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class ResendOtpRequest
{
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly ?int $amount = null,
        public readonly ?string $paymentCode = null,
    ) {
    }
}
