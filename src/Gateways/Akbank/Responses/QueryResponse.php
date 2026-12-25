<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Responses;

use OmniPayment\Gateways\Akbank\Support\AkbankJson;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $rows = self::rows($raw);
        $transactions = [];
        $saleAmount = 0;
        $reversedAmount = 0;
        $hasSale = false;
        $hasCancel = false;
        $hasRefund = false;
        $saleRrn = null;
        $saleAuth = null;
        $installment = 1;

        foreach ($rows as $row) {
            $txnCode = AkbankJson::stringOrNull($row['txnCode'] ?? null) ?? '';
            $responseCode = AkbankJson::stringOrNull($row['responseCode'] ?? null) ?? '';
            $amount = AkbankJson::amountToMinor($row['amount'] ?? null);
            $approved = $responseCode === AkbankJson::SUCCESS;
            $rrn = AkbankJson::stringOrNull($row['rrn'] ?? null);
            if ($rrn === '0') {
                $rrn = null;
            }

            $transactions[] = [
                'orderId' => AkbankJson::stringOrNull($row['orderId'] ?? null) ?? $orderId,
                'txnCode' => $txnCode !== '' ? $txnCode : null,
                'responseCode' => $responseCode !== '' ? $responseCode : null,
                'amount' => $amount,
                'rrn' => $rrn,
                'authCode' => AkbankJson::stringOrNull($row['authCode'] ?? null),
                'txnDateTime' => AkbankJson::stringOrNull($row['txnDateTime'] ?? null),
                'installCount' => isset($row['installCount']) ? max(1, (int) $row['installCount']) : null,
                'maskedCardNumber' => AkbankJson::stringOrNull($row['maskedCardNumber'] ?? null),
            ];

            if (!$approved || $amount === null) {
                continue;
            }

            if (in_array($txnCode, AkbankJson::SALE_CODES, true)) {
                $hasSale = true;
                $saleAmount += $amount;
                $saleRrn = $rrn ?? $saleRrn;
                $saleAuth = AkbankJson::stringOrNull($row['authCode'] ?? null) ?? $saleAuth;
                $installment = isset($row['installCount']) ? max(1, (int) $row['installCount']) : $installment;
            } elseif ($txnCode === '1003') {
                $hasCancel = true;
                $reversedAmount += $amount;
            } elseif ($txnCode === '1002') {
                $hasRefund = true;
                $reversedAmount += $amount;
            }
        }

        $remaining = max(0, $saleAmount - $reversedAmount);
        $apiCode = AkbankJson::stringOrNull($raw['responseCode'] ?? null);
        $notFound = in_array($apiCode, AkbankJson::NOT_FOUND_CODES, true);
        $historyReadable = AkbankJson::isSuccessful($raw) || $notFound;
        $pending = !$hasSale && $historyReadable && !$hasCancel && !$hasRefund;
        $paid = $hasSale && $remaining > 0;
        $status = match (true) {
            $paid => 'paid',
            $hasCancel && $remaining === 0 => 'cancelled',
            $hasRefund && $remaining === 0 => 'refunded',
            $pending => 'pending',
            default => 'failed',
        };

        if ($transactions === [] && $saleRrn === null) {
            $transactions[] = [
                'orderId' => $orderId,
                'txnCode' => null,
                'responseCode' => $apiCode,
                'amount' => null,
                'rrn' => AkbankJson::rrn($raw),
                'authCode' => AkbankJson::authCode($raw),
                'txnDateTime' => AkbankJson::stringOrNull($raw['txnDateTime'] ?? null),
                'installCount' => null,
                'maskedCardNumber' => null,
            ];
        }

        $transactions[0]['remainingAmount'] = $remaining;
        $transactions[0]['saleAmount'] = $hasSale ? $saleAmount : null;
        $transactions[0]['transactionid'] = $saleRrn ?? AkbankJson::rrn($raw);
        $transactions[0]['installment'] = $installment;

        return new QueryResponseModel(
            success: $paid,
            resultCode: AkbankJson::resultCode($raw),
            resultDetail: AkbankJson::resultDetail($raw),
            transactions: $transactions,
            raw: $raw,
            pending: $pending && !$paid,
            status: $status,
        );
    }

    public static function remainingAmount(QueryResponseModel $query): int
    {
        $remaining = $query->transactions[0]['remainingAmount'] ?? 0;

        return is_int($remaining) ? $remaining : 0;
    }

    public static function saleAmount(QueryResponseModel $query): ?int
    {
        $amount = $query->transactions[0]['saleAmount'] ?? null;

        return is_int($amount) ? $amount : null;
    }

    public static function transactionId(QueryResponseModel $query): ?string
    {
        $transactionId = $query->transactions[0]['transactionid'] ?? null;
        if (!is_string($transactionId) || trim($transactionId) === '') {
            return null;
        }

        return trim($transactionId);
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function rows(array $raw): array
    {
        $list = $raw['txnDetailList'] ?? [];
        if (!is_array($list)) {
            return [];
        }

        $rows = [];
        foreach ($list as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
