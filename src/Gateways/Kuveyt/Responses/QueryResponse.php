<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Responses;

use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $result = self::detailResult($raw);
        $contract = is_array($result['Value']['OrderContract'] ?? null) ? $result['Value']['OrderContract'] : [];
        $code = KuveytXml::stringOrNull($contract['ResponseCode'] ?? null)
            ?? KuveytXml::stringOrNull($result['Results']['Result']['ErrorCode'] ?? null);
        $orderStatus = (int) ($contract['LastOrderStatus'] ?? 0);
        $amount = KuveytXml::amountToMinor($contract['FirstAmount'] ?? null);

        $status = match (true) {
            $orderStatus === 6 => 'cancelled',
            $orderStatus === 4 || $orderStatus === 5 => 'refunded',
            $code === '00' && $orderStatus === 1 => 'paid',
            $code === '00' => 'paid',
            $contract === [] => 'failed',
            default => 'failed',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $code,
            resultDetail: KuveytXml::stringOrNull($contract['ResponseExplain'] ?? null)
                ?? KuveytXml::stringOrNull($result['Results']['Result']['ErrorMessage'] ?? null),
            transactions: [[
                'orderId' => KuveytXml::stringOrNull($contract['MerchantOrderId'] ?? null) ?? $orderId,
                'transactionid' => KuveytXml::stringOrNull($contract['Stan'] ?? null)
                    ?? KuveytXml::stringOrNull($contract['OrderId'] ?? null),
                'amount' => $amount,
                'txnType' => KuveytXml::stringOrNull($contract['TransactionType'] ?? null),
                'txnResult' => $orderStatus > 0 ? (string) $orderStatus : null,
                'authCode' => KuveytXml::stringOrNull($contract['ProvNumber'] ?? null),
                'hostRefNum' => KuveytXml::stringOrNull($contract['RRN'] ?? null),
                'remoteOrderId' => KuveytXml::stringOrNull($contract['OrderId'] ?? null),
            ]],
            raw: $raw,
            pending: false,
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

    public static function rrn(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['hostRefNum'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function stan(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['transactionid'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function authCode(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['authCode'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function detailResult(array $raw): array
    {
        $body = is_array($raw['Body'] ?? null) ? $raw['Body'] : $raw;
        $response = $body['GetMerchantOrderDetailResponse'] ?? $raw['GetMerchantOrderDetailResponse'] ?? [];
        if (!is_array($response)) {
            return [];
        }
        $result = $response['GetMerchantOrderDetailResult'] ?? [];

        return is_array($result) ? $result : [];
    }
}
