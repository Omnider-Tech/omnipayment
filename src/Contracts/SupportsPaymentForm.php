<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;

interface SupportsPaymentForm
{
    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse;

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse;
}
