<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Response\PaymentResponse;

interface PaymentGatewayInterface
{
    public function name(): string;

    public function pay(PaymentRequest $request): PaymentResponse;
}
