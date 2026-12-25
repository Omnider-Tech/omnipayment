<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class QueryDetailedRequest
{
    public function __construct(
        public readonly string $orderId,
    ) {
    }
}
