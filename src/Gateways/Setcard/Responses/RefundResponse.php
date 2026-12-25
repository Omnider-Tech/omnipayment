<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\RefundResponse as RefundResponseModel;
use OmniPayment\Models\Response\TransactionStatus;

final class RefundResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromCancel(array $raw, string $orderId): RefundResponseModel
    {
        return self::map($raw, $orderId, RefundResponseModel::class);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromPartialCancel(array $raw, string $orderId): PartialRefundResponse
    {
        return self::map($raw, $orderId, PartialRefundResponse::class);
    }

    /**
     * @template T of RefundResponseModel
     * @param array<string, mixed> $raw
     * @param class-string<T> $class
     * @return T
     */
    private static function map(array $raw, string $orderId, string $class): RefundResponseModel
    {
        $data = PaymentResponse::responseData($raw);
        $errorCode = self::code($raw['errorCode'] ?? $raw['ErrorCode'] ?? null);
        $success = $errorCode === '0';
        $reference = self::stringOrNull($data['ReferenceNumber'] ?? $data['referenceNumber'] ?? null);

        return new $class(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: $reference,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: $errorCode !== '' ? $errorCode : null,
            resultDetail: self::stringOrNull($raw['errorMessage'] ?? $raw['ErrorMessage'] ?? null),
            raw: $raw,
        );
    }

    private static function code(mixed $value): string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }
}
