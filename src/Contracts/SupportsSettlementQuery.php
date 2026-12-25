<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Response\OpenBatchResponse;
use OmniPayment\Models\Response\SettlementDetailResponse;
use OmniPayment\Models\Response\SettlementResponse;

interface SupportsSettlementQuery
{
    public function settlement(SettlementRequest $request): SettlementResponse;

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse;

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse;
}
