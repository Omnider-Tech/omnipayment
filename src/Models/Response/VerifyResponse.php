<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class VerifyResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $status,
        public readonly ?string $mdStatus,
        public readonly ?string $eci,
        public readonly ?string $cavv,
        public readonly ?string $mpiTransactionId,
        public readonly array $raw = [],
        public readonly ?int $amount = null,
        public readonly ?string $currency = null,
        public readonly int $installment = 1,
    ) {
    }
}
