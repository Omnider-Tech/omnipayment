<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\VerifyResponse;

interface SupportsThreeD
{
    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse;

    public function verify(VerifyRequest $request): VerifyResponse;
}
