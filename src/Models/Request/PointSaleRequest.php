<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Order;

final class PointSaleRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly Card $card,
        public readonly ?string $clientIp = null,
        public readonly string $currency = 'TRY',
        public readonly string $pointCode = '949',
        public readonly ?Order $order = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $eci = null,
        public readonly ?string $cavv = null,
        public readonly ?string $mpiTransactionId = null,
    ) {
    }
}
