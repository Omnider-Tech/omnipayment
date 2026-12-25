<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Order;

final class PaymentFormRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly Order $order,
        public readonly string $successUrl,
        public readonly string $errorUrl,
        public readonly string $currency = 'TRY',
        public readonly ?string $clientIp = null,
        public readonly ?string $customerEmail = null,
    ) {
    }
}
