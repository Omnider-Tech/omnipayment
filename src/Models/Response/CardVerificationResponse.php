<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class CardVerificationResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $transactionId,
        public readonly ?string $authCode,
        public readonly ?string $rrn,
        public readonly ?int $amount,
        public readonly ?string $currency,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
