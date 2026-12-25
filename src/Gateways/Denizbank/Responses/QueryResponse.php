<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Responses;

use OmniPayment\Gateways\Denizbank\Support\InterPosResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $procReturnCode = InterPosResponse::pick($raw, 'ProcReturnCode');
        $txnType = strtoupper((string) (InterPosResponse::pick($raw, 'TxnType') ?? ''));
        $amount = InterPosResponse::amountToMinor(InterPosResponse::pick($raw, 'PurchAmount'));
        $transactionId = InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'TransId'))
            ?? InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'HostRefNum'));
        $voidDate = InterPosResponse::pick($raw, 'VoidDate');
        $voided = $voidDate !== null && $voidDate !== '1.1.0001 00:00:00';
        $refundedAmount = InterPosResponse::amountToMinor(InterPosResponse::pick($raw, 'RefundedAmount'));
        $refunded = $refundedAmount !== null && $refundedAmount > 0;

        $status = match (true) {
            $voided => 'cancelled',
            $refunded => 'refunded',
            $procReturnCode === '00' && $txnType === 'PREAUTH' => 'authorized',
            $procReturnCode === '00' => 'paid',
            $procReturnCode !== null && $procReturnCode !== '00' => 'failed',
            default => 'pending',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $procReturnCode,
            resultDetail: InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'ErrorMessage')),
            transactions: [[
                'orderId' => InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'OrderId')) ?? $orderId,
                'transactionid' => $transactionId,
                'amount' => $amount,
                'txnType' => $txnType !== '' ? $txnType : null,
                'authCode' => InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'AuthCode')),
                'hostRefNum' => InterPosResponse::stringOrNull(InterPosResponse::pick($raw, 'HostRefNum')),
            ]],
            raw: InterPosResponse::sanitize($raw),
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
