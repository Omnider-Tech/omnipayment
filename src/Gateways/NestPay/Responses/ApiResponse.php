<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Responses;

use OmniPayment\Gateways\NestPay\Support\NestPayXml;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;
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
        $raw = NestPayXml::sanitize($raw);
        $success = NestPayXml::isSuccessful($raw);
        $extra = NestPayXml::extra($raw);
        $recurringId = NestPayXml::stringOrNull($extra['RECURRINGID'] ?? null);
        if ($recurringId !== null) {
            $raw['recurringId'] = $recurringId;
        }

        return new PaymentResponse(
            success: $success,
            status: $success ? ($preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid) : TransactionStatus::Failed,
            transactionId: NestPayXml::stringOrNull($raw['TransId'] ?? null),
            orderId: NestPayXml::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: NestPayXml::stringOrNull($raw['AuthCode'] ?? null),
            rrn: NestPayXml::stringOrNull($raw['HostRefNum'] ?? null),
            resultCode: NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            raw: $raw,
            installment: max(1, $installment),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function recurringCancel(array $raw, string $recurringId): RecurringUpdateResponse
    {
        return new RecurringUpdateResponse(
            success: NestPayXml::isSuccessful($raw),
            resultCode: NestPayXml::stringOrNull($raw['ProcReturnCode'] ?? null),
            resultDetail: NestPayXml::stringOrNull($raw['ErrMsg'] ?? null),
            batchOrderId: $recurringId,
            raw: NestPayXml::sanitize($raw),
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
