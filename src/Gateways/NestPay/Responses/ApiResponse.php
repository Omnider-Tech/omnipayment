<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Responses;

use OmniPayment\Gateways\NestPay\Support\NestPayXml;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;

final class ApiResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function refund(array $raw, string $orderId): RefundResponse
    {
        return self::map($raw, $orderId, TransactionStatus::Refunded, RefundResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function partialRefund(array $raw, string $orderId): PartialRefundResponse
    {
        return self::map($raw, $orderId, TransactionStatus::Refunded, PartialRefundResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function cancel(array $raw, string $orderId): CancelResponse
    {
        return self::map($raw, $orderId, TransactionStatus::Cancelled, CancelResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function capture(array $raw, string $orderId): CaptureResponse
    {
        return self::map($raw, $orderId, TransactionStatus::Captured, CaptureResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     * @param class-string<RefundResponse|CancelResponse|CaptureResponse|PartialRefundResponse> $class
     */
    private static function map(array $raw, string $orderId, TransactionStatus $successStatus, string $class): RefundResponse|CancelResponse|CaptureResponse|PartialRefundResponse
    {
        $success = NestPayXml::isSuccessful($raw);
        $transactionId = NestPayXml::stringOrNull($raw['TransId'] ?? null);

        return new $class(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: $transactionId,
            orderId: NestPayXml::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: NestPayXml::stringOrNull($raw['AuthCode'] ?? null),
            rrn: NestPayXml::stringOrNull($raw['HostRefNum'] ?? null),
            resultCode: NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            raw: $raw,
        );
    }
}
