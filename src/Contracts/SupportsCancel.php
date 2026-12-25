<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Response\CancelResponse;

interface SupportsCancel
{
    public function cancel(CancelRequest $request): CancelResponse;
}
