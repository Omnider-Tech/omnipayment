<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Response\QueryDetailedResponse;

interface SupportsQueryDetailed
{
    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse;
}
