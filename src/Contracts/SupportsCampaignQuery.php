<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\CampaignQueryRequest;
use OmniPayment\Models\Response\CampaignQueryResponse;

interface SupportsCampaignQuery
{
    public function queryCampaigns(?CampaignQueryRequest $request = null): CampaignQueryResponse;
}
