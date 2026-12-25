<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class CampaignQueryRequest
{
    public function __construct(
        public readonly ?string $transactionId = null,
    ) {
    }
}
