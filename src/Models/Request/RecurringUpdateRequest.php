<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class RecurringUpdateRequest
{
    public function __construct(
        public readonly string $batchOrderId,
        public readonly ?string $newExpiry = null,
        public readonly ?string $newPan = null,
        public readonly ?string $status = null,
        public readonly ?string $newProcessTime = null,
        public readonly ?int $installmentCount = null,
        public readonly ?string $orderDescription = null,
    ) {
    }
}
