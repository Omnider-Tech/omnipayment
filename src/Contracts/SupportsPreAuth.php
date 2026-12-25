<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Response\PreAuthResponse;

interface SupportsPreAuth
{
    public function preAuth(PreAuthRequest $request): PreAuthResponse;
}
