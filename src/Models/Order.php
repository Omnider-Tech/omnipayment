<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class Order
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $description = null,
    ) {
    }
}
