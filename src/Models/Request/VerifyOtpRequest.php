<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class VerifyOtpRequest
{
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly int $amount,
        public readonly string $otpCode,
        public readonly ?string $otpRefCode = null,
        public readonly ?string $paymentCode = null,
        public readonly ?int $productId = null,
        public readonly ?int $walletId = null,
    ) {
    }
}
