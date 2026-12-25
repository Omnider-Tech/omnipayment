<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Order;

final class RecurringRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly Card $card,
        public readonly string $frequencyType,
        public readonly int $frequency,
        public readonly int $installmentCount,
        public readonly string $triggerDate,
        public readonly ?string $clientIp = null,
        public readonly string $currency = 'TRY',
        public readonly ?Order $order = null,
        public readonly ?string $customerNumber = null,
        public readonly ?string $customerName = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $eci = null,
        public readonly ?string $cavv = null,
        public readonly ?string $mpiTransactionId = null,
        public readonly ?string $endDate = null,
    ) {
    }
}
