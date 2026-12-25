<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class PaymentFormResponse
{
    /**
     * @param array<string, string> $fields
     */
    public function __construct(
        public readonly string $action,
        public readonly string $html,
        public readonly array $fields,
        public readonly string $orderId,
        public readonly int $amount,
    ) {
    }
}
