<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Order;

final class InstallmentQueryRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly Card $card,
        public readonly int $installment,
        public readonly string $currency = 'TRY',
        public readonly ?string $clientIp = null,
        public readonly ?Order $order = null,
        public readonly ?string $transactionId = null,
    ) {
    }
}
