<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Responses;

use OmniPayment\Gateways\Garanti\Support\GarantiXml;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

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
}
