<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\CardVerificationRequest;
use OmniPayment\Models\Response\CardVerificationResponse;

interface SupportsCardVerification
{
    public function verifyCard(CardVerificationRequest $request): CardVerificationResponse;
}
