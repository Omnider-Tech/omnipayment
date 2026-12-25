<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class InstallmentQueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly int $installment,
        public readonly int $amount,
        public readonly ?int $vftAmount,
        public readonly string $currency,
        public readonly ?string $transactionId,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
