<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Responses;

use OmniPayment\Gateways\NestPay\Support\NestPayXml;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;
use OmniPayment\Models\Response\RecurringQueryResponse;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $extra = NestPayXml::extra($raw);
        $orderStatus = $extra['ORDERSTATUS'] ?? '';
        $compound = str_contains($orderStatus, ':');
        $transStat = strtoupper($extra['TRANS_STAT'] ?? ($compound ? '' : $orderStatus));
        $chargeType = strtoupper($extra['CHARGE_TYPE_CD'] ?? '');
        $amount = NestPayXml::amountToMinor(
            $extra['CAPTURE_AMT'] ?? $extra['ORIG_TRANS_AMT'] ?? null,
            $compound,
        );
        $transactionId = NestPayXml::stringOrNull($extra['TRANS_ID'] ?? null)
            ?? NestPayXml::stringOrNull($raw['TransId'] ?? null);
        $authCode = NestPayXml::stringOrNull($extra['AUTH_CODE'] ?? null)
            ?? NestPayXml::stringOrNull($raw['AuthCode'] ?? null);

        $status = match (true) {
            in_array($transStat, ['S', 'C'], true) && $chargeType !== 'C' => 'paid',
            $transStat === 'A' => 'authorized',
            in_array($transStat, ['V', 'CNCL'], true) => 'cancelled',
            $chargeType === 'C' => 'refunded',
            $transStat === '' || $transStat === 'PN' => 'pending',
            default => 'failed',
        };

        $paid = $status === 'paid';
        $isPending = $status === 'pending';

        return new QueryResponseModel(
            success: $paid,
            resultCode: NestPayXml::stringOrNull($extra['PROC_RET_CD'] ?? null)
                ?? NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            transactions: [[
                'orderId' => NestPayXml::stringOrNull($extra['ORD_ID'] ?? null) ?? $orderId,
                'transactionid' => $transactionId,
                'amount' => $amount,
                'transStat' => $transStat !== '' ? $transStat : null,
                'chargeType' => $chargeType !== '' ? $chargeType : null,
                'authCode' => $authCode,
                'hostRefNum' => NestPayXml::stringOrNull($extra['HOST_REF_NUM'] ?? null),
            ]],
            raw: $raw,
            pending: $isPending,
            status: $status,
        );
    }

    public static function amount(QueryResponseModel $query): ?int
    {
        $amount = $query->transactions[0]['amount'] ?? null;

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
     */
    public static function fromHistory(array $raw, string $orderId): QueryDetailedResponse
    {
        $extra = NestPayXml::extra($raw);
        $rows = self::historyRows($extra);
        $saleAmount = null;
        $refundTotal = 0;
        $refunds = [];
        $status = 'failed';
        $pending = false;

        foreach ($rows as $row) {
            $chargeType = strtoupper((string) ($row['chargeType'] ?? ''));
            $transStat = strtoupper((string) ($row['transStat'] ?? ''));
            $amount = is_int($row['amount'] ?? null) ? $row['amount'] : null;

            if ($chargeType === 'C') {
                $refundTotal += $amount ?? 0;
                $refunds[] = [
                    'referenceNumber' => NestPayXml::stringOrNull($row['transactionId'] ?? null) ?? $orderId,
                    'amount' => $amount,
                    'transactionDate' => NestPayXml::stringOrNull($row['captureDate'] ?? $row['authDate'] ?? null),
                ];
                continue;
            }

            if ($saleAmount === null && $amount !== null) {
                $saleAmount = $amount;
            }

            $status = match (true) {
                in_array($transStat, ['S', 'C'], true) => 'paid',
                $transStat === 'A' => 'authorized',
                in_array($transStat, ['V', 'CNCL'], true) => 'cancelled',
                $transStat === '' || $transStat === 'PN' => 'pending',
                default => $status,
            };
            $pending = $status === 'pending';
        }

        if ($refundTotal > 0 && $status === 'paid') {
            $status = 'refunded';
        }

        $success = NestPayXml::isSuccessful($raw) || $rows !== [];

        return new QueryDetailedResponse(
            success: $success && $status !== 'failed',
            resultCode: NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            orderId: NestPayXml::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            status: $rows === [] ? ($success ? 'pending' : 'failed') : $status,
            transactionAmount: $saleAmount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $saleAmount !== null ? $saleAmount - $refundTotal : null,
            refunds: $refunds,
            raw: $raw,
            pending: $pending || ($rows === [] && $success),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRecurring(array $raw, string $recurringId): RecurringQueryResponse
    {
        $extra = NestPayXml::extra($raw);
        $count = (int) ($extra['RECURRINGCOUNT'] ?? 0);
        $items = [];
        $total = 0;

        for ($index = 1; $index <= max($count, 121); $index++) {
            $suffix = '_' . $index;
            if (!isset($extra['TRANS_STAT' . $suffix]) && !isset($extra['ORD_ID' . $suffix]) && !isset($extra['ORIG_TRANS_AMT' . $suffix])) {
                if ($count > 0 && $index > $count) {
                    break;
                }
                if ($count === 0) {
                    continue;
                }
            }

            if (!isset($extra['TRANS_STAT' . $suffix]) && !isset($extra['ORD_ID' . $suffix]) && !isset($extra['ORIG_TRANS_AMT' . $suffix])) {
                continue;
            }

            $amount = NestPayXml::amountToMinor($extra['CAPTURE_AMT' . $suffix] ?? $extra['ORIG_TRANS_AMT' . $suffix] ?? null, true);
            $total += $amount ?? 0;
            $items[] = [
                'orderId' => NestPayXml::stringOrNull($extra['ORD_ID' . $suffix] ?? null),
                'transactionId' => NestPayXml::stringOrNull($extra['TRANS_ID' . $suffix] ?? null),
                'amount' => $amount,
                'transStat' => NestPayXml::stringOrNull($extra['TRANS_STAT' . $suffix] ?? null),
                'chargeType' => NestPayXml::stringOrNull($extra['CHARGE_TYPE_CD' . $suffix] ?? null),
                'authCode' => NestPayXml::stringOrNull($extra['AUTH_CODE' . $suffix] ?? null),
                'plannedStart' => NestPayXml::stringOrNull($extra['PLANNED_START_DTTM' . $suffix] ?? null),
                'procReturnCode' => NestPayXml::stringOrNull($extra['PROC_RET_CD' . $suffix] ?? null),
            ];

            if ($count > 0 && $index >= $count) {
                break;
            }
        }

        $found = $items !== [] || isset($extra['RECURRINGID']) || isset($extra['RECURRINGCOUNT']);

        return new RecurringQueryResponse(
            success: $found,
            resultCode: NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            batchOrderId: NestPayXml::stringOrNull($extra['RECURRINGID'] ?? null) ?? $recurringId,
            totalAmount: $total,
            items: $items,
            raw: $raw,
        );
    }

    /**
     * @param array<string, string> $extra
     * @return list<array<string, mixed>>
     */
    private static function historyRows(array $extra): array
    {
        $count = (int) ($extra['TRXCOUNT'] ?? 0);
        $rows = [];
        $limit = $count > 0 ? $count : 50;

        for ($index = 1; $index <= $limit; $index++) {
            $line = $extra['TRX' . $index] ?? '';
            if ($line === '') {
                if ($count > 0) {
                    continue;
                }
                break;
            }

            $parts = str_contains($line, "\t") ? explode("\t", $line) : (preg_split('/\s{2,}/', $line) ?: []);

            $orig = NestPayXml::amountToMinor($parts[2] ?? null, true);
            $capture = NestPayXml::amountToMinor($parts[3] ?? null, true);
            $rows[] = [
                'chargeType' => $parts[0] ?? null,
                'transStat' => $parts[1] ?? null,
                'amount' => $capture ?? $orig,
                'authDate' => NestPayXml::stringOrNull($parts[4] ?? null),
                'captureDate' => NestPayXml::stringOrNull($parts[5] ?? null),
                'voidDate' => NestPayXml::stringOrNull($parts[6] ?? null),
                'hostRefNum' => NestPayXml::stringOrNull($parts[7] ?? null),
                'authCode' => NestPayXml::stringOrNull($parts[8] ?? null),
                'procReturnCode' => NestPayXml::stringOrNull($parts[9] ?? null),
                'transactionId' => NestPayXml::stringOrNull($parts[10] ?? null),
                'settleId' => NestPayXml::stringOrNull($parts[11] ?? null),
            ];
        }

        return $rows;
    }
}
