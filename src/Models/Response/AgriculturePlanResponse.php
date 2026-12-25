<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class AgriculturePlanResponse
{
    /**
     * @param list<array{maturityPeriod: int, frequency: int}> $plans
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly array $plans,
        public readonly ?string $transactionId,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
