<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Responses;

use OmniPayment\Gateways\Garanti\Support\GarantiXml;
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
        $inq = GarantiXml::orderInq($raw);
        $code = GarantiXml::stringOrNull($inq['Code'] ?? null) ?? GarantiXml::responseCode($raw);
        $orderStatus = strtoupper((string) ($inq['Status'] ?? ''));
        $chargeType = strtoupper((string) ($inq['ChargeType'] ?? ''));
        $authAmount = GarantiXml::amountToMinor($inq['AuthAmount'] ?? null);
        $preAuthAmount = GarantiXml::amountToMinor($inq['PreAuthAmount'] ?? null);
        $amount = ($authAmount !== null && $authAmount > 0) ? $authAmount : $preAuthAmount;
        $transactionId = GarantiXml::retrefNum($raw);
        $authCode = GarantiXml::stringOrNull($inq['AuthCode'] ?? null)
            ?? GarantiXml::stringOrNull((is_array($raw['Transaction'] ?? null) ? $raw['Transaction']['AuthCode'] ?? null : null));

        $status = match (true) {
            in_array($orderStatus, ['VOID', 'CANCEL', 'CANCELLED', 'IPTAL'], true) => 'cancelled',
            in_array($orderStatus, ['REFUND', 'REFUNDED', 'IADE'], true) => 'refunded',
            $orderStatus === 'WAITINGPOSTAUTH' => 'authorized',
            $code === '00' && $chargeType === 'PREAUTH' && ($authAmount === null || $authAmount === 0) => 'authorized',
            $code === '00' => 'paid',
            $code !== null && $code !== '00' => 'failed',
            default => 'pending',
        };

        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $code,
            resultDetail: GarantiXml::stringOrNull($inq['SysErrMsg'] ?? null) ?? GarantiXml::responseMessage($raw),
            transactions: [[
                'orderId' => GarantiXml::stringOrNull($order['OrderID'] ?? null) ?? $orderId,
                'transactionid' => $transactionId,
                'amount' => $amount,
                'txnType' => $chargeType !== '' ? $chargeType : null,
                'txnResult' => $orderStatus !== '' ? $orderStatus : null,
                'authCode' => $authCode,
                'hostRefNum' => $transactionId,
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

    public static function retrefNum(QueryResponseModel $query): ?string
    {
        return self::transactionId($query);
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
            $type = strtoupper((string) ($row['Type'] ?? $row['ChargeType'] ?? ''));
            $rowStatus = strtoupper((string) ($row['Status'] ?? ''));
            $authAmount = GarantiXml::amountToMinor($row['AuthAmount'] ?? null);
            $preAuthAmount = GarantiXml::amountToMinor($row['PreAuthAmount'] ?? null);
            $amount = ($authAmount !== null && $authAmount > 0) ? $authAmount : $preAuthAmount;
            $refundAmount = GarantiXml::amountToMinor($row['RefundAmount'] ?? $row['AuthAmount'] ?? null);

            if (in_array($type, ['REFUND', 'CREDIT'], true) || in_array($rowStatus, ['REFUND', 'REFUNDED', 'IADE'], true)) {
                $refundTotal += $refundAmount ?? $amount ?? 0;
                $refunds[] = [
                    'referenceNumber' => GarantiXml::stringOrNull($row['RetrefNum'] ?? null) ?? $orderId,
                    'amount' => $refundAmount ?? $amount,
                    'transactionDate' => GarantiXml::stringOrNull($row['RefundDate'] ?? $row['AuthDate'] ?? null),
                ];
                continue;
            }

            if (in_array($type, ['VOID', 'CANCEL'], true) || in_array($rowStatus, ['VOID', 'CANCEL', 'CANCELLED', 'IPTAL'], true)) {
                $voided = true;
                continue;
            }

            if ($saleAmount === null && $amount !== null) {
                $saleAmount = $amount;
            }

            $status = match (true) {
                $rowStatus === 'WAITINGPOSTAUTH' => 'authorized',
                $type === 'PREAUTH' && ($authAmount === null || $authAmount === 0) => 'authorized',
                in_array($rowStatus, ['APPROVED', 'SUCCESS', ''], true) || ($authAmount !== null && $authAmount > 0) => 'paid',
                default => $status,
            };
            $pending = false;
        }

        if ($voided) {
            $status = 'cancelled';
        } elseif ($refundTotal > 0 && in_array($status, ['paid', 'authorized'], true)) {
            $status = 'refunded';
        }

        $code = GarantiXml::responseCode($raw);
        $success = $rows !== [] || $code === '00';
        if ($rows === [] && $code !== null && $code !== '00') {
            $success = false;
            $status = 'failed';
        } elseif ($rows === [] && $success) {
            $status = 'pending';
            $pending = true;
        }

        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];

        return new QueryDetailedResponse(
            success: $success && $status !== 'failed',
            resultCode: $code,
            resultDetail: GarantiXml::responseMessage($raw),
            orderId: GarantiXml::stringOrNull($order['OrderID'] ?? null) ?? $orderId,
            status: $status,
            transactionAmount: $saleAmount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $saleAmount !== null ? $saleAmount - $refundTotal : null,
            refunds: $refunds,
            raw: GarantiXml::sanitize($raw),
            pending: $pending,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRecurring(array $raw, string $recurringId): RecurringQueryResponse
    {
        $rows = self::historyRows($raw);
        $items = [];
        $total = 0;
        foreach ($rows as $row) {
            $authAmount = GarantiXml::amountToMinor($row['AuthAmount'] ?? null);
            $preAuthAmount = GarantiXml::amountToMinor($row['PreAuthAmount'] ?? null);
            $amount = ($authAmount !== null && $authAmount > 0) ? $authAmount : $preAuthAmount;
            $total += $amount ?? 0;
            $items[] = [
                'orderId' => $recurringId,
                'transactionId' => GarantiXml::stringOrNull($row['RetrefNum'] ?? null),
                'amount' => $amount,
                'status' => GarantiXml::stringOrNull($row['Status'] ?? null),
                'authCode' => GarantiXml::stringOrNull($row['AuthCode'] ?? null),
                'authDate' => GarantiXml::stringOrNull($row['AuthDate'] ?? null),
            ];
        }

        $code = GarantiXml::responseCode($raw);

        return new RecurringQueryResponse(
            success: $code === '00' || $items !== [],
            resultCode: $code,
            resultDetail: GarantiXml::responseMessage($raw),
            batchOrderId: $recurringId,
            totalAmount: $total,
            items: $items,
            raw: GarantiXml::sanitize($raw),
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function fromBin(array $raw, string $bin): array
    {
        $info = self::binInfo($raw);

        return [
            'bin' => $bin,
            'bankName' => GarantiXml::stringOrNull($info['BankName'] ?? $info['bankName'] ?? null),
            'cardType' => GarantiXml::stringOrNull($info['CardType'] ?? $info['cardType'] ?? null),
            'organization' => GarantiXml::stringOrNull($info['Organization'] ?? $info['CardBrand'] ?? null),
            'commercial' => GarantiXml::stringOrNull($info['Commercial'] ?? null),
            'raw' => GarantiXml::sanitize($raw),
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function historyRows(array $raw): array
    {
        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];
        $hist = $order['OrderHistInqResult'] ?? $order['OrderHistoryInqResult'] ?? [];
        if (!is_array($hist)) {
            $hist = [];
        }

        $list = $hist['OrderTxnList']['OrderTxn'] ?? $hist['OrderTxn'] ?? $hist['OrderTxnList'] ?? null;
        if ($list === null && isset($order['OrderInqResult']) && is_array($order['OrderInqResult'])) {
            return [$order['OrderInqResult']];
        }
        if (!is_array($list)) {
            return [];
        }
        if (self::isAssocTxn($list)) {
            return [$list];
        }

        $rows = [];
        foreach ($list as $item) {
            if (is_array($item) && self::isAssocTxn($item)) {
                $rows[] = $item;
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function binInfo(array $raw): array
    {
        $candidates = [
            $raw['BINInqResult']['BINList']['BIN'] ?? null,
            $raw['BINInqResult']['BINList']['BINInfo'] ?? null,
            $raw['Transaction']['BINList']['BIN'] ?? null,
            $raw['Transaction']['BINList']['BINInfo'] ?? null,
            $raw['Transaction']['BINInqResult']['BINList']['BIN'] ?? null,
            $raw['CardInfo'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            if (self::isAssocBin($candidate)) {
                return $candidate;
            }
            foreach ($candidate as $item) {
                if (is_array($item) && self::isAssocBin($item)) {
                    return $item;
                }
            }
        }

        return [];
    }

    /**
     * @param array<mixed> $row
     */
    private static function isAssocTxn(array $row): bool
    {
        return isset($row['Status']) || isset($row['AuthAmount']) || isset($row['RetrefNum']) || isset($row['Type']) || isset($row['ChargeType']);
    }

    /**
     * @param array<mixed> $row
     */
    private static function isAssocBin(array $row): bool
    {
        return isset($row['BankName']) || isset($row['CardType']) || isset($row['BINNum']) || isset($row['Organization']);
    }
}
