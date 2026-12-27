<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Responses;

use OmniPayment\Gateways\Denizbank\Support\InterPosResponse;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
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
     */
    public static function payment(array $raw, string $orderId, int $installment, bool $preAuth): PaymentResponse
    {
        $raw = InterPosResponse::sanitize($raw);
        $success = InterPosResponse::isSuccessful($raw);

        return new PaymentResponse(
            success: $success,
            status: $success ? ($preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid) : TransactionStatus::Failed,
            transactionId: InterPosResponse::stringOrNull($raw['TransId'] ?? null)
                ?? InterPosResponse::stringOrNull($raw['HostRefNum'] ?? null),
            orderId: InterPosResponse::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: InterPosResponse::stringOrNull($raw['AuthCode'] ?? null),
            rrn: InterPosResponse::stringOrNull($raw['HostRefNum'] ?? null),
            resultCode: InterPosResponse::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: InterPosResponse::stringOrNull($raw['ErrorMessage'] ?? null),
            raw: $raw,
            installment: max(1, $installment),
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @template T of RefundResponse|CancelResponse|CaptureResponse|PartialRefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private static function map(array $raw, string $orderId, TransactionStatus $successStatus, string $class): \OmniPayment\Models\Response\PaymentResponse
    {
        $raw = InterPosResponse::sanitize($raw);
        $success = InterPosResponse::isSuccessful($raw);
        $transactionId = InterPosResponse::stringOrNull($raw['TransId'] ?? null)
            ?? InterPosResponse::stringOrNull($raw['HostRefNum'] ?? null);

        return new $class(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: $transactionId,
            orderId: InterPosResponse::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: InterPosResponse::stringOrNull($raw['AuthCode'] ?? null),
            rrn: InterPosResponse::stringOrNull($raw['HostRefNum'] ?? null),
            resultCode: InterPosResponse::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: InterPosResponse::stringOrNull($raw['ErrorMessage'] ?? null),
            raw: $raw,
        );
    }
}
