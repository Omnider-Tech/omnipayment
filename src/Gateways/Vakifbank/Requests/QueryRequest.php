<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\QueryException;
use OmniPayment\Models\Request\QueryRequest as QueryRequestModel;

final class QueryRequest
{
    public static function toXml(QueryRequestModel $request, string $merchantId, string $password): string
    {
        $transactionId = trim($request->transactionId);
        $orderId = trim((string) $request->orderId);

        if ($transactionId === '' && $orderId === '') {
            throw new QueryException('Vakıfbank search requires TransactionId or OrderId.');
        }

        self::assertDate($request->startDate, 'startDate');
        self::assertDate($request->endDate, 'endDate');

        $xml = '<SearchRequest>';
        $xml .= '<MerchantCriteria>';
        $xml .= '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>';
        $xml .= '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>';
        $xml .= '</MerchantCriteria>';

        if ($request->startDate || $request->endDate) {
            $xml .= '<DateCriteria>';
            if ($request->startDate) {
                $xml .= '<StartDate>' . self::escape($request->startDate) . '</StartDate>';
            }
            if ($request->endDate) {
                $xml .= '<EndDate>' . self::escape($request->endDate) . '</EndDate>';
            }
            $xml .= '</DateCriteria>';
        }

        $xml .= '<TransactionCriteria>';
        if ($transactionId !== '') {
            $xml .= '<TransactionId>' . self::escape($transactionId) . '</TransactionId>';
        }
        if ($orderId !== '') {
            $xml .= '<OrderId>' . self::escape($orderId) . '</OrderId>';
        }
        if ($request->authCode !== null && $request->authCode !== '') {
            $xml .= '<AuthCode>' . self::escape($request->authCode) . '</AuthCode>';
        }
        $xml .= '</TransactionCriteria>';
        $xml .= '</SearchRequest>';

        return $xml;
    }

    private static function assertDate(?string $date, string $field): void
    {
        if ($date === null || $date === '') {
            return;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new QueryException("Vakıfbank search {$field} must be yyyy-MM-dd.");
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
