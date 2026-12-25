<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Order;

final class AgricultureCardRequest
{
    public function __construct(
        public readonly Card $card,
        public readonly ?string $clientIp = null,
        public readonly ?Order $order = null,
        public readonly ?string $transactionId = null,
    ) {
    }
}
