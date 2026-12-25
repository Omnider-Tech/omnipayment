<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
use OmniPayment\Models\Response\OtpResponse;

interface SupportsOtp
{
    public function verifyOtp(VerifyOtpRequest $request): OtpResponse;

    public function resendOtp(ResendOtpRequest $request): OtpResponse;
}
