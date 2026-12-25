<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Response\QueryResponse;

interface SupportsQuery
{
    public function query(QueryRequest $request): QueryResponse;
}
