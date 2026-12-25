<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Responses;

use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $apiStatus = strtolower((string) ($raw['status'] ?? ''));
        $paymentStatus = strtoupper((string) ($raw['paymentStatus'] ?? ''));
        $phase = strtoupper((string) ($raw['phase'] ?? ''));
        $fraudStatus = isset($raw['fraudStatus']) ? (int) $raw['fraudStatus'] : null;
        $amount = IyzicoJson::amountToMinor($raw['paidPrice'] ?? $raw['price'] ?? null);
        $paymentId = IyzicoJson::stringOrNull($raw['paymentId'] ?? null);
        $basketId = IyzicoJson::stringOrNull($raw['basketId'] ?? $raw['conversationId'] ?? null) ?? $orderId;

        $status = match (true) {
            $apiStatus !== 'success' => 'failed',
            $fraudStatus === -1 => 'failed',
            $paymentStatus === 'FAILURE' => 'failed',
            in_array($paymentStatus, ['INIT_THREEDS', 'CALLBACK_THREEDS', 'BKM_POS_SELECTED', 'CALLBACK_PECCO', 'INIT_APM', 'INIT_CONTACTLESS'], true) => 'pending',
            $fraudStatus === 0 => 'pending',
            $phase === 'PRE_AUTH' && $paymentStatus === 'SUCCESS' => 'authorized',
            $paymentStatus === 'SUCCESS' || ($apiStatus === 'success' && $paymentId !== null && $paymentStatus === '') => 'paid',
            default => 'pending',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? ($paymentStatus !== '' ? $paymentStatus : $apiStatus),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? ($paymentStatus !== '' ? $paymentStatus : $apiStatus),
            transactions: [[
                'orderId' => $basketId,
                'transactionid' => $paymentId,
                'amount' => $amount,
                'txnType' => $phase !== '' ? $phase : null,
                'txnResult' => $paymentStatus !== '' ? $paymentStatus : $apiStatus,
                'authCode' => IyzicoJson::stringOrNull($raw['authCode'] ?? null),
                'hostRefNum' => IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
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

    public static function basketAmount(QueryResponseModel $query): ?int
    {
        return IyzicoJson::amountToMinor($query->raw['price'] ?? null);
    }

    public static function amountsMatch(QueryResponseModel $query, int $expected): bool
    {
        $price = self::basketAmount($query);
        $paid = self::amount($query);

        if ($price !== null) {
            return $price === $expected && ($paid === null || $paid > 0);
        }

        return $paid === null || $paid >= $expected;
    }

    public static function surchargeAmount(QueryResponseModel $query): ?int
    {
        $price = self::basketAmount($query);
        $paid = self::amount($query);
        if ($price === null || $paid === null || $paid <= $price) {
            return null;
        }

        return $paid - $price;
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
