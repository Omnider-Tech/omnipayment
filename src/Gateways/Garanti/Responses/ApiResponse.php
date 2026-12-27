<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Responses;

use OmniPayment\Gateways\Garanti\Support\GarantiXml;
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
        $raw = GarantiXml::sanitize($raw);
        $success = GarantiXml::isSuccessful($raw);
        $transaction = is_array($raw['Transaction'] ?? null) ? $raw['Transaction'] : [];
        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];
        $retref = GarantiXml::retrefNum($raw);

        return new PaymentResponse(
            success: $success,
            status: $success ? ($preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid) : TransactionStatus::Failed,
            transactionId: $retref,
            orderId: GarantiXml::stringOrNull($order['OrderID'] ?? null) ?? $orderId,
            authCode: GarantiXml::stringOrNull($transaction['AuthCode'] ?? null),
            rrn: $retref,
            resultCode: GarantiXml::responseCode($raw),
            resultDetail: GarantiXml::responseMessage($raw),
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
        $success = GarantiXml::isSuccessful($raw);
        $transaction = is_array($raw['Transaction'] ?? null) ? $raw['Transaction'] : [];
        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];
        $retref = GarantiXml::retrefNum($raw);

        return new $class(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: $retref,
            orderId: GarantiXml::stringOrNull($order['OrderID'] ?? null) ?? $orderId,
            authCode: GarantiXml::stringOrNull($transaction['AuthCode'] ?? null),
            rrn: $retref,
            resultCode: GarantiXml::responseCode($raw),
            resultDetail: GarantiXml::responseMessage($raw),
            raw: $raw,
        );
    }
}
