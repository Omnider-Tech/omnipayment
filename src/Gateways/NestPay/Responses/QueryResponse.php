<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Responses;

use OmniPayment\Gateways\NestPay\Support\NestPayXml;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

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
}
