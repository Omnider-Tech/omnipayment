<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

use OmniPayment\Models\StoredCard;

final class ListCardsResponse
{
    /**
     * @param list<StoredCard> $cards
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $customerNumber,
        public readonly array $cards,
        public readonly int $pageIndex,
        public readonly int $pageSize,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
