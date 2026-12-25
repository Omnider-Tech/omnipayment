<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

use OmniPayment\Support\Currency;

final class CorrectionRequest
{
    /**
     * @return array{terminalNo: int, referenceNo: int, amount: float}
     */
    public static function payload(int $terminalNo, int $referenceId, int $amountMinor): array
    {
        return [
            'terminalNo' => $terminalNo,
            'referenceNo' => $referenceId,
            'amount' => (float) Currency::toDecimal($amountMinor),
        ];
    }
}
