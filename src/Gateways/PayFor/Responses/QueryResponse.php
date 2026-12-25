<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Responses;

use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $procReturnCode = PayForXml::stringOrNull($raw['ProcReturnCode'] ?? null);
        $txnType = strtoupper((string) ($raw['TxnType'] ?? ''));
        $txnResult = strtoupper((string) ($raw['TxnResult'] ?? ''));
        $amount = PayForXml::amountToMinor($raw['PurchAmount'] ?? null);
        $transactionId = PayForXml::stringOrNull($raw['TransId'] ?? null)
            ?? PayForXml::stringOrNull($raw['HostRefNum'] ?? null);
        $voided = strtolower((string) ($raw['IsVoided'] ?? '')) === 'true';
        $refunded = strtolower((string) ($raw['IsRefunded'] ?? '')) === 'true';

        $status = match (true) {
            $voided => 'cancelled',
            $refunded => 'refunded',
            $procReturnCode === '00' && $txnType === 'PREAUTH' => 'authorized',
            $procReturnCode === '00' => 'paid',
            $txnResult === 'FAILED' || ($procReturnCode !== null && $procReturnCode !== '00') => 'failed',
            default => 'pending',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $procReturnCode,
            resultDetail: PayForXml::stringOrNull($raw['ErrMsg'] ?? null),
            transactions: [[
                'orderId' => PayForXml::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
                'transactionid' => $transactionId,
                'amount' => $amount,
                'txnType' => $txnType !== '' ? $txnType : null,
                'txnResult' => $txnResult !== '' ? $txnResult : null,
                'authCode' => PayForXml::stringOrNull($raw['AuthCode'] ?? null),
                'hostRefNum' => PayForXml::stringOrNull($raw['HostRefNum'] ?? null),
            ]],
            raw: $raw,
            pending: $status === 'pending',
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
        $rows = self::historyRows($raw);
        $saleAmount = null;
        $refundTotal = 0;
        $refunds = [];
        $status = 'failed';
        $pending = false;
        $voided = false;

        foreach ($rows as $row) {
            $txnType = strtoupper((string) ($row['TxnType'] ?? ''));
            $procReturnCode = PayForXml::stringOrNull($row['ProcReturnCode'] ?? null);
            $amount = PayForXml::amountToMinor($row['PurchAmount'] ?? null);
            $approved = $procReturnCode === '00';

            if (in_array($txnType, ['REFUND', 'CREDIT'], true)) {
                if ($approved) {
                    $refundTotal += $amount ?? 0;
                    $refunds[] = [
                        'referenceNumber' => PayForXml::stringOrNull($row['HostRefNum'] ?? null)
                            ?? PayForXml::stringOrNull($row['TransId'] ?? null)
                            ?? $orderId,
                        'amount' => $amount,
                        'transactionDate' => PayForXml::stringOrNull($row['InsertDatetime'] ?? null),
                    ];
                }
                continue;
            }

            if (in_array($txnType, ['VOID', 'CANCEL'], true) && $approved) {
                $voided = true;
                continue;
            }

            if ($saleAmount === null && $amount !== null) {
                $saleAmount = $amount;
            }

            if (!$approved && $procReturnCode !== null) {
                $status = $status === 'failed' ? 'failed' : $status;
                continue;
            }

            $status = match (true) {
                $txnType === 'PREAUTH' => 'authorized',
                in_array($txnType, ['AUTH', 'POSTAUTH', ''], true) => 'paid',
                default => $status,
            };
            $pending = false;
        }

        if ($voided) {
            $status = 'cancelled';
        } elseif ($refundTotal > 0 && in_array($status, ['paid', 'authorized'], true)) {
            $status = 'refunded';
        }

        $topCode = PayForXml::stringOrNull($raw['ProcReturnCode'] ?? null);
        $success = $rows !== [] || $topCode === '00';
        if ($rows === [] && $topCode !== null && $topCode !== '00') {
            $success = false;
            $status = 'failed';
        } elseif ($rows === [] && $success) {
            $status = 'pending';
            $pending = true;
        }

        return new QueryDetailedResponse(
            success: $success && $status !== 'failed',
            resultCode: $topCode ?? PayForXml::stringOrNull($rows[0]['ProcReturnCode'] ?? null),
            resultDetail: PayForXml::stringOrNull($raw['ErrMsg'] ?? null),
            orderId: PayForXml::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            status: $status,
            transactionAmount: $saleAmount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $saleAmount !== null ? $saleAmount - $refundTotal : null,
            refunds: $refunds,
            raw: PayForXml::sanitize($raw),
            pending: $pending,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function historyRows(array $raw): array
    {
        $extended = $raw['PaymentRequestExtended'] ?? $raw['PaymentRequest'] ?? null;
        if ($extended === null && isset($raw['TxnType'])) {
            return [$raw];
        }
        if (!is_array($extended)) {
            return [];
        }

        if (isset($extended['PaymentRequest']) && is_array($extended['PaymentRequest'])) {
            $extended = $extended['PaymentRequest'];
        }

        if (self::isAssocTxn($extended)) {
            return [$extended];
        }

        $rows = [];
        foreach ($extended as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['PaymentRequest']) && is_array($item['PaymentRequest'])) {
                $rows[] = $item['PaymentRequest'];
                continue;
            }
            if (self::isAssocTxn($item)) {
                $rows[] = $item;
            }
        }

        return $rows;
    }

    /**
     * @param array<mixed> $row
     */
    private static function isAssocTxn(array $row): bool
    {
        return isset($row['TxnType']) || isset($row['ProcReturnCode']) || isset($row['PurchAmount']);
    }
}
