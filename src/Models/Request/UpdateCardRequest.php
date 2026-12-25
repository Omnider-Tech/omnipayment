<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;

final class UpdateCardRequest
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly string $panCode,
        public readonly Card $card,
    ) {
    }
}
