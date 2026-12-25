<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\PaymentResponse;

interface SupportsInstallmentQuery
{
    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse;

    public function vftPay(PaymentRequest $request): PaymentResponse;
}
