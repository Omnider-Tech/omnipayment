<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class StatusRequest
{
    /**
     * @return array{ReferenceId: int, MerchantNo: int, TerminalNo: int}
     */
    public static function payload(int $referenceId, int $merchantNo, int $terminalNo): array
    {
        return [
            'ReferenceId' => $referenceId,
            'MerchantNo' => $merchantNo,
            'TerminalNo' => $terminalNo,
        ];
    }
}
