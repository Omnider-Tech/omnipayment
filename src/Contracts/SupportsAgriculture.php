<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\AgricultureCardRequest;
use OmniPayment\Models\Request\AgricultureFlexRefundRequest;
use OmniPayment\Models\Request\AgricultureFlexSaleRequest;
use OmniPayment\Models\Request\AgricultureSaleRequest;
use OmniPayment\Models\Response\AgricultureLimitResponse;
use OmniPayment\Models\Response\AgriculturePlanResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\RefundResponse;

interface SupportsAgriculture
{
    public function agricultureSale(AgricultureSaleRequest $request): PaymentResponse;

    public function agricultureFlexSale(AgricultureFlexSaleRequest $request): PaymentResponse;

    public function agricultureLimit(AgricultureCardRequest $request): AgricultureLimitResponse;

    public function agriculturePlan(AgricultureCardRequest $request): AgriculturePlanResponse;

    public function agricultureFlexRefund(AgricultureFlexRefundRequest $request): RefundResponse;
}
