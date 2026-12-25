<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class DeleteCardRequest
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly string $panCode,
    ) {
    }
}
