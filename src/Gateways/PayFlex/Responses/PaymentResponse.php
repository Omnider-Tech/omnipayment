<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Responses;

use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PaymentResponse as PaymentResponseModel;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Installment;

final class PaymentResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromVpos(array $raw, TransactionStatus $successStatus = TransactionStatus::Paid): PaymentResponseModel
    {
        $resultCode = self::stringOrNull($raw['ResultCode'] ?? null);
        $success = $resultCode === '0000';

        return new PaymentResponseModel(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            orderId: self::stringOrNull($raw['OrderId'] ?? null),
            authCode: self::stringOrNull($raw['AuthCode'] ?? null),
            rrn: self::stringOrNull($raw['Rrn'] ?? null),
            resultCode: $resultCode,
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
            installment: Installment::fromBank($raw['NumberOfInstallments'] ?? null),
            vftAmount: self::decimalToMinor($raw['VftAmount'] ?? null),
            surchargeAmount: self::decimalToMinor($raw['SurchargeAmount'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function preAuth(array $raw): PreAuthResponse
    {
        $base = self::fromVpos($raw, TransactionStatus::Authorized);

        return new PreAuthResponse(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
            $base->installment,
            $base->vftAmount,
            $base->surchargeAmount,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function capture(array $raw): CaptureResponse
    {
        $base = self::fromVpos($raw, TransactionStatus::Captured);

        return new CaptureResponse(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
            $base->installment,
            $base->vftAmount,
            $base->surchargeAmount,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function cancel(array $raw): CancelResponse
    {
        $base = self::fromVpos($raw, TransactionStatus::Cancelled);

        return new CancelResponse(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
            $base->installment,
            $base->vftAmount,
            $base->surchargeAmount,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function reversal(array $raw): ReversalResponse
    {
        $base = self::fromVpos($raw, TransactionStatus::Reversed);

        return new ReversalResponse(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
            $base->installment,
            $base->vftAmount,
            $base->surchargeAmount,
        );
    }

    private static function decimalToMinor(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return Currency::toMinor((string) $value);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || !is_scalar($value)) {
            return null;
        }

        return (string) $value;
    }
}
