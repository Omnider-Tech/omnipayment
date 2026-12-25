<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class StoredCard
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly ?string $panCode,
        public readonly ?string $panMasked,
        public readonly ?string $expireDate,
        public readonly ?string $cardHolderName,
        public readonly bool $isActive,
        public readonly ?int $customerPanId = null,
        public readonly ?int $customerId = null,
    ) {
    }
}
