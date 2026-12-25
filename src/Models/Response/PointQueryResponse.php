<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class PointQueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly int $totalPoint,
        public readonly ?string $transactionId,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
