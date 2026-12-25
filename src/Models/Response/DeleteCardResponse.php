<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class DeleteCardResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $customerNumber,
        public readonly string $panCode,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
