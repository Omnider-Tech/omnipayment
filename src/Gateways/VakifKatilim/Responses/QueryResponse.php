<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $contract = VakifKatilimXml::orderContract($raw);
        $code = VakifKatilimXml::stringOrNull($contract['ResponseCode'] ?? null)
            ?? VakifKatilimXml::responseCode($raw);
        $orderStatus = (int) ($contract['LastOrderStatus'] ?? $contract['OrderStatus'] ?? 0);
        $amount = VakifKatilimXml::amountToMinor($contract['FirstAmount'] ?? $contract['Amount'] ?? $contract['FECAmount'] ?? null);

        $status = match (true) {
            $orderStatus === 6 => 'cancelled',
            $orderStatus === 4 || $orderStatus === 5 => 'refunded',
            $orderStatus === 2 => 'authorized',
            $code === '00' => 'paid',
            $code !== null && $code !== '00' => 'failed',
            default => 'pending',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($contract['ResponseExplain'] ?? null)
                ?? VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            transactions: [[
                'orderId' => VakifKatilimXml::stringOrNull($contract['MerchantOrderId'] ?? null) ?? $orderId,
                'transactionid' => VakifKatilimXml::stringOrNull($contract['Stan'] ?? null)
                    ?? VakifKatilimXml::stringOrNull($contract['OrderId'] ?? null),
                'amount' => $amount,
                'txnType' => VakifKatilimXml::stringOrNull($contract['TransactionType'] ?? null),
                'txnResult' => $orderStatus > 0 ? (string) $orderStatus : null,
                'authCode' => VakifKatilimXml::stringOrNull($contract['ProvNumber'] ?? $contract['ProvisionNumber'] ?? null),
                'hostRefNum' => VakifKatilimXml::stringOrNull($contract['RRN'] ?? null),
                'remoteOrderId' => VakifKatilimXml::stringOrNull($contract['OrderId'] ?? null),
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

    public static function remoteOrderId(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['remoteOrderId'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function transactionId(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['transactionid'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
