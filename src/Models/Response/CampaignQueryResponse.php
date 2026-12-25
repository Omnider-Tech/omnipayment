<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

use OmniPayment\Models\Campaign;

final class CampaignQueryResponse
{
    /**
     * @param list<Campaign> $campaigns
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $success,
        public readonly array $campaigns,
        public readonly ?string $transactionId,
        public readonly ?string $hostResponseCode,
        public readonly ?string $hostResponseMessage,
        public readonly ?string $resultCode,
        public readonly ?string $resultDetail,
        public readonly array $raw = [],
    ) {
    }
}
