<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Models\Response\PaymentResponse as PaymentResponseModel;
use OmniPayment\Models\Response\TransactionStatus;

final class PaymentResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromCreateQr(array $raw, string $orderId): PaymentResponseModel
    {
        $data = self::responseData($raw);
        $qrCode = self::stringOrNull($data['QRCode'] ?? $data['QrCode'] ?? null);
        $reference = self::stringOrNull($data['ReferenceNumber'] ?? $data['referenceNumber'] ?? null);
        $success = self::isSuccessful($raw['isSuccessfull'] ?? $raw['IsSuccessfull'] ?? null) && $qrCode !== null;

        return new PaymentResponseModel(
            success: $success,
            status: $success ? TransactionStatus::Pending : TransactionStatus::Failed,
            transactionId: $reference,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: self::stringOrNull($raw['errorCode'] ?? $raw['ErrorCode'] ?? null),
            resultDetail: self::stringOrNull($raw['errorMessage'] ?? $raw['ErrorMessage'] ?? null),
            raw: $raw,
            qrCode: $qrCode,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function responseData(array $raw): array
    {
        $data = $raw['responseData'] ?? $raw['ResponseData'] ?? [];

        return is_array($data) ? $data : [];
    }

    public static function isSuccessful(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }
}
