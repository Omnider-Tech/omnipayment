<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Models\Response\ReversalResponse as ReversalResponseModel;
use OmniPayment\Models\Response\TransactionStatus;

final class ReversalResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromReversal(array $raw, string $orderId): ReversalResponseModel
    {
        $data = PaymentResponse::responseData($raw);
        $errorCode = self::code($raw['errorCode'] ?? $raw['ErrorCode'] ?? null);
        $success = $errorCode === '0';
        $reference = self::stringOrNull($data['ReferenceNumber'] ?? $data['referenceNumber'] ?? null);

        return new ReversalResponseModel(
            success: $success,
            status: $success ? TransactionStatus::Reversed : TransactionStatus::Failed,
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
