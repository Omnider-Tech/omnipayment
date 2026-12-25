<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class OtpRequest
{
    /**
     * @return array{ReferenceId: int, MerchantNo: int, TerminalNo: int, TransactionAmount: int, OtpCode: string}
     */
    public static function verify(int $referenceId, int $merchantNo, int $terminalNo, int $amount, string $otpCode): array
    {
        return AmountRequest::payload($referenceId, $merchantNo, $terminalNo, $amount) + [
            'OtpCode' => $otpCode,
        ];
    }
}
