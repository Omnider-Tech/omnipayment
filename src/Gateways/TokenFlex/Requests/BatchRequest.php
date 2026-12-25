<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class BatchRequest
{
    /**
     * @return array{MerchantNo: int, TerminalNo: int}
     */
    public static function merchant(int $merchantNo, int $terminalNo): array
    {
        return [
            'MerchantNo' => $merchantNo,
            'TerminalNo' => $terminalNo,
        ];
    }

    /**
     * @return array{MerchantNo: int, TerminalNo: int, BatchNo: int}
     */
    public static function withBatch(int $merchantNo, int $terminalNo, int $batchNo): array
    {
        return self::merchant($merchantNo, $terminalNo) + ['BatchNo' => $batchNo];
    }
}
