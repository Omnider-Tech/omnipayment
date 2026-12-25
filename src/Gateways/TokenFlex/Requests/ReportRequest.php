<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class ReportRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function byDate(
        int $merchantNo,
        int $terminalNo,
        string $date,
        ?int $filterMerchantNo = null,
        ?int $filterTerminalNo = null,
    ): array {
        return BatchRequest::merchant($merchantNo, $terminalNo) + [
            'Date' => $date,
            'FilterMerchantNo' => $filterMerchantNo,
            'FilterTerminalNo' => $filterTerminalNo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function byRange(int $merchantNo, int $terminalNo, string $startDate, string $endDate): array
    {
        return BatchRequest::merchant($merchantNo, $terminalNo) + [
            'StartDate' => $startDate,
            'EndDate' => $endDate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function nonApplication(
        int $merchantNo,
        int $terminalNo,
        string $startDate,
        string $endDate,
        int $filterMerchantNo,
        ?int $filterTerminalNo = null,
    ): array {
        return self::byRange($merchantNo, $terminalNo, $startDate, $endDate) + [
            'FilterMerchantNo' => $filterMerchantNo,
            'FilterTerminalNo' => $filterTerminalNo,
        ];
    }
}
