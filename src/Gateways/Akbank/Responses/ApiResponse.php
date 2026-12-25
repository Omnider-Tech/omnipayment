<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Responses;

use OmniPayment\Gateways\Akbank\Support\AkbankJson;
use OmniPayment\Models\Response\CancelResponse;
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
        $success = AkbankJson::isSuccessful($raw);
        $rrn = AkbankJson::rrn($raw);

        return new RefundResponse(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: $rrn,
            orderId: AkbankJson::orderId($raw) ?? $orderId,
            authCode: AkbankJson::authCode($raw),
            rrn: $rrn,
            resultCode: AkbankJson::resultCode($raw),
            resultDetail: AkbankJson::resultDetail($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function partialRefund(array $raw, string $orderId): PartialRefundResponse
    {
        $refund = self::refund($raw, $orderId);

        return new PartialRefundResponse(
            success: $refund->success,
            status: $refund->status,
            transactionId: $refund->transactionId,
            orderId: $refund->orderId,
            authCode: $refund->authCode,
            rrn: $refund->rrn,
            resultCode: $refund->resultCode,
            resultDetail: $refund->resultDetail,
            raw: $refund->raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function cancel(array $raw, string $orderId): CancelResponse
    {
        $success = AkbankJson::isSuccessful($raw);
        $rrn = AkbankJson::rrn($raw);

        return new CancelResponse(
            success: $success,
            status: $success ? TransactionStatus::Cancelled : TransactionStatus::Failed,
            transactionId: $rrn,
            orderId: AkbankJson::orderId($raw) ?? $orderId,
            authCode: AkbankJson::authCode($raw),
            rrn: $rrn,
            resultCode: AkbankJson::resultCode($raw),
            resultDetail: AkbankJson::resultDetail($raw),
            raw: $raw,
        );
    }
}
