<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Responses;

use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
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
    public static function cancel(array $raw, string $orderId): CancelResponse
    {
        return new CancelResponse(...self::fields($raw, $orderId, TransactionStatus::Cancelled));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function refund(array $raw, string $orderId): RefundResponse
    {
        return new RefundResponse(...self::fields($raw, $orderId, TransactionStatus::Refunded));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function partialRefund(array $raw, string $orderId): PartialRefundResponse
    {
        return new PartialRefundResponse(...self::fields($raw, $orderId, TransactionStatus::Refunded));
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function capture(array $raw, string $orderId): CaptureResponse
    {
        return new CaptureResponse(...self::fields($raw, $orderId, TransactionStatus::Captured));
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{success: bool, status: TransactionStatus, transactionId: ?string, orderId: ?string, authCode: ?string, rrn: ?string, resultCode: ?string, resultDetail: ?string, raw: array<string, mixed>}
     */
    private static function fields(array $raw, string $orderId, TransactionStatus $okStatus): array
    {
        $success = IyzicoJson::isApiSuccess($raw);

        return [
            'success' => $success,
            'status' => $success ? $okStatus : TransactionStatus::Failed,
            'transactionId' => IyzicoJson::stringOrNull($raw['paymentId'] ?? null),
            'orderId' => IyzicoJson::stringOrNull($raw['conversationId'] ?? $raw['basketId'] ?? null) ?? $orderId,
            'authCode' => IyzicoJson::stringOrNull($raw['authCode'] ?? null),
            'rrn' => IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
            'resultCode' => IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? ($success ? 'success' : 'failure'),
            'resultDetail' => IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? ($success ? 'success' : 'failure'),
            'raw' => $raw,
        ];
    }
}
