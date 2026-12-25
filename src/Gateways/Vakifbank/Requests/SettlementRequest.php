<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\SettlementException;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest as SettlementRequestModel;

final class SettlementRequest
{
    public static function settlement(SettlementRequestModel $request, string $merchantId, string $password): string
    {
        self::assertDate($request->startDate, 'startDate');
        self::assertDate($request->endDate, 'endDate');

        return '<SettlementRequest>'
            . self::merchantCriteria($merchantId, $password)
            . self::dateCriteria($request->startDate, $request->endDate)
            . '</SettlementRequest>';
    }

    public static function detail(SettlementDetailRequest $request, string $merchantId, string $password): string
    {
        self::assertDate($request->startDate, 'startDate');
        self::assertDate($request->endDate, 'endDate');

        if ($request->pageIndex < 1) {
            throw new SettlementException('Vakıfbank settlement detail PageIndex must be at least 1.');
        }

        if ($request->pageSize < 1 || $request->pageSize > 50) {
            throw new SettlementException('Vakıfbank settlement detail PageSize must be between 1 and 50.');
        }

        return '<SettlementDetailRequest>'
            . self::merchantCriteria($merchantId, $password)
            . self::dateCriteria($request->startDate, $request->endDate)
            . '<PagedRequestInfo>'
            . '<PageIndex>' . $request->pageIndex . '</PageIndex>'
            . '<PageSize>' . $request->pageSize . '</PageSize>'
            . '</PagedRequestInfo>'
            . '</SettlementDetailRequest>';
    }

    public static function openBatch(OpenBatchRequest $request, string $merchantId, string $password, string $terminalNo): string
    {
        $terminalId = trim((string) ($request->terminalId ?: $terminalNo));
        if ($terminalId === '') {
            throw new SettlementException('HostTerminalId is required for Vakıfbank open batch query.');
        }

        return '<SucceededOpenBatchTransactionsRequest>'
            . self::merchantCriteria($merchantId, $password)
            . '<HostTerminalId>' . self::escape($terminalId) . '</HostTerminalId>'
            . '</SucceededOpenBatchTransactionsRequest>';
    }

    private static function merchantCriteria(string $merchantId, string $password): string
    {
        return '<MerchantCriteria>'
            . '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>'
            . '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>'
            . '</MerchantCriteria>';
    }

    private static function dateCriteria(string $startDate, string $endDate): string
    {
        return '<DateCriteria>'
            . '<StartDate>' . self::escape($startDate) . '</StartDate>'
            . '<EndDate>' . self::escape($endDate) . '</EndDate>'
            . '</DateCriteria>';
    }

    private static function assertDate(string $date, string $field): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new SettlementException("Vakıfbank settlement {$field} must be yyyy-MM-dd.");
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
