<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;

final class TokenizeRequest
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly Card $card,
    ) {
    }
}
