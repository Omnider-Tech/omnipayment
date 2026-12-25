<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Customer;
use OmniPayment\Models\Order;

final class PreAuthRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency = 'TRY',
        public readonly ?Card $card = null,
        public readonly ?Order $order = null,
        public readonly ?Customer $customer = null,
        public readonly ?string $clientIp = null,
        public readonly int $installment = 1,
        public readonly ?string $transactionId = null,
        public readonly ?string $eci = null,
        public readonly ?string $cavv = null,
        public readonly ?string $mpiTransactionId = null,
    ) {
    }
}
