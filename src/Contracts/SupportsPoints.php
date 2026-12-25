<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PointQueryRequest;
use OmniPayment\Models\Request\PointSaleRequest;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PointQueryResponse;

interface SupportsPoints
{
    public function queryPoints(PointQueryRequest $request): PointQueryResponse;

    public function payWithPoints(PointSaleRequest $request): PaymentResponse;
}
