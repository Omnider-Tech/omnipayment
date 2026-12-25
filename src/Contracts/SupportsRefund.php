<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\RefundResponse;

interface SupportsRefund
{
    public function refund(RefundRequest $request): RefundResponse;
}
