<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class CustomerResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $customerNumber,
        public readonly bool $alreadyExists,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
