<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\AgricultureInstallment;

final class AgricultureFlexRefundRequest
{
    /**
     * @param list<AgricultureInstallment> $installments
     */
    public function __construct(
        public readonly string $referenceTransactionId,
        public readonly int $amount,
        public readonly array $installments,
        public readonly ?string $clientIp = null,
        public readonly ?string $transactionId = null,
    ) {
    }
}
