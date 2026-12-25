<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\ReversalResponse;

interface SupportsReversal
{
    public function reversal(ReversalRequest $request): ReversalResponse;
}
