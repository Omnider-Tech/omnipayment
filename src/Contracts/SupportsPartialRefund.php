<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Response\PartialRefundResponse;

interface SupportsPartialRefund
{
    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse;
}
