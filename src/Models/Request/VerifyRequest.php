<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class VerifyRequest
{
    /**
     * @param array<string, mixed> $payload Bank callback POST fields. PAN/CVV are ignored.
     */
    public function __construct(
        public readonly array $payload,
        public readonly string $verifyEnrollmentRequestId,
        public readonly int $amount,
        public readonly string $currency = 'TRY',
        public readonly ?int $installment = null,
    ) {
    }
}
