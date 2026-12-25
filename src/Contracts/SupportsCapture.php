<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Response\CaptureResponse;

interface SupportsCapture
{
    public function capture(CaptureRequest $request): CaptureResponse;
}
