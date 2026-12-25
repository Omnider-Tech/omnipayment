<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class Customer
{
    public function __construct(
        public readonly ?string $id = null,
        public readonly ?string $name = null,
        public readonly ?string $email = null,
        public readonly ?string $ip = null,
    ) {
    }
}
