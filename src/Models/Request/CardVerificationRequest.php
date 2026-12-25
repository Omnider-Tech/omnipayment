<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;

final class CardVerificationRequest
{
    public function __construct(
        public readonly Card $card,
        public readonly ?string $clientIp = null,
        public readonly ?string $transactionId = null,
    ) {
    }
}
