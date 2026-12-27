<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Responses;

use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;

final class ApiResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function payment(array $raw, string $orderId): PaymentResponse
    {
        $success = KuveytXml::responseCode($raw) === '00';

        return new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: KuveytXml::stringOrNull($raw['Stan'] ?? null) ?? KuveytXml::stringOrNull($raw['OrderId'] ?? null),
            orderId: KuveytXml::stringOrNull($raw['MerchantOrderId'] ?? null) ?? $orderId,
            authCode: KuveytXml::stringOrNull($raw['ProvisionNumber'] ?? null),
            rrn: KuveytXml::stringOrNull($raw['RRN'] ?? null),
            resultCode: KuveytXml::responseCode($raw),
            resultDetail: KuveytXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function cancel(array $raw, string $orderId): CancelResponse
    {
        return self::mapSoap($raw, $orderId, 'SaleReversal', TransactionStatus::Cancelled, CancelResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function refund(array $raw, string $orderId, bool $partial): RefundResponse|PartialRefundResponse
    {
        $operation = $partial ? 'PartialDrawback' : 'DrawBack';
        $class = $partial ? PartialRefundResponse::class : RefundResponse::class;

        return self::mapSoap($raw, $orderId, $operation, TransactionStatus::Refunded, $class);
    }

    /**
     * @param array<string, mixed> $raw
     * @template T of CancelResponse|RefundResponse|PartialRefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private static function mapSoap(
        array $raw,
        string $orderId,
        string $operation,
        TransactionStatus $successStatus,
        string $class,
    ): CancelResponse|RefundResponse|PartialRefundResponse {
        $body = is_array($raw['Body'] ?? null) ? $raw['Body'] : $raw;
        $response = $body[$operation . 'Response'] ?? [];
        $result = is_array($response) ? ($response[$operation . 'Result'] ?? []) : [];
        $value = is_array($result) && is_array($result['Value'] ?? null) ? $result['Value'] : [];
        $code = KuveytXml::stringOrNull($value['ResponseCode'] ?? null);
        $success = $code === '00';

        return new $class(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: KuveytXml::stringOrNull($value['Stan'] ?? null),
            orderId: KuveytXml::stringOrNull($value['MerchantOrderId'] ?? null) ?? $orderId,
            authCode: KuveytXml::stringOrNull($value['ProvisionNumber'] ?? null),
            rrn: KuveytXml::stringOrNull($value['RRN'] ?? null),
            resultCode: $code,
            resultDetail: KuveytXml::stringOrNull($value['ResponseMessage'] ?? null)
                ?? KuveytXml::stringOrNull($result['Results']['Result']['ErrorMessage'] ?? null),
            raw: $raw,
        );
    }
}
