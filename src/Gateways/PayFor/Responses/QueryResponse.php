<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Responses;

use OmniPayment\Gateways\PayFor\Support\PayForXml;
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
}
