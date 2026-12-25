<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class PaymentFormVerifyRequest
{
    /**
     * @param array<string, mixed> $payload Callback fields. Multinet may also include storedRequestId.
     */
    public function __construct(
        public readonly array $payload,
        public readonly string $orderId,
        public readonly int $amount,
        public readonly string $currency = 'TRY',
        public readonly ?string $requestId = null,
    ) {
    }
}
