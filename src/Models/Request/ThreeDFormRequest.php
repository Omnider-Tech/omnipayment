<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Order;

final class ThreeDFormRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly Card $card,
        public readonly string $successUrl,
        public readonly string $failureUrl,
        public readonly string $currency = 'TRY',
        public readonly ?Order $order = null,
        public readonly ?string $verifyEnrollmentRequestId = null,
        public readonly int $installment = 1,
        public readonly ?string $clientIp = null,
        public readonly bool $isRecurring = false,
        public readonly ?int $recurringFrequency = null,
        public readonly ?string $recurringEndDate = null,
        public readonly ?string $recurringFrequencyType = null,
        public readonly ?int $recurringInstallmentCount = null,
        public readonly ?string $recurringTriggerDate = null,
    ) {
    }
}
