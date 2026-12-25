<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

class PaymentResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly TransactionStatus $status,
        public readonly ?string $transactionId,
        public readonly ?string $orderId,
        public readonly ?string $authCode,
        public readonly ?string $rrn,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
        public readonly int $installment = 1,
        public readonly ?int $vftAmount = null,
        public readonly ?int $surchargeAmount = null,
        public readonly ?string $qrCode = null,
    ) {
    }
}
