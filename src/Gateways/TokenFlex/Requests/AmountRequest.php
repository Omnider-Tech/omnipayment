<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class AmountRequest
{
    /**
     * @return array{ReferenceId: int, MerchantNo: int, TerminalNo: int, TransactionAmount: int}
     */
    public static function payload(int $referenceId, int $merchantNo, int $terminalNo, int $amount): array
    {
        return StatusRequest::payload($referenceId, $merchantNo, $terminalNo) + [
            'TransactionAmount' => $amount,
        ];
    }
}
