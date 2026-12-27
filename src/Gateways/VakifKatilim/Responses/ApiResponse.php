<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;

final class ApiResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function payment(array $raw, string $orderId): PaymentResponse
    {
        $success = VakifKatilimXml::responseCode($raw) === '00';

        return new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: VakifKatilimXml::stringOrNull($raw['Stan'] ?? null) ?? VakifKatilimXml::stringOrNull($raw['OrderId'] ?? null),
            orderId: VakifKatilimXml::stringOrNull($raw['MerchantOrderId'] ?? null) ?? $orderId,
            authCode: VakifKatilimXml::stringOrNull($raw['ProvisionNumber'] ?? null),
            rrn: VakifKatilimXml::stringOrNull($raw['RRN'] ?? null),
            resultCode: VakifKatilimXml::responseCode($raw),
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function preAuth(array $raw, string $orderId): PreAuthResponse
    {
        $payment = self::payment($raw, $orderId);

        return new PreAuthResponse(
            success: $payment->success,
            status: $payment->success ? TransactionStatus::Authorized : TransactionStatus::Failed,
            transactionId: $payment->transactionId,
            orderId: $payment->orderId,
            authCode: $payment->authCode,
            rrn: $payment->rrn,
            resultCode: $payment->resultCode,
            resultDetail: $payment->resultDetail,
            raw: $payment->raw,
        );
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
    public static function capture(array $raw, string $orderId): CaptureResponse
    {
        return self::map($raw, $orderId, TransactionStatus::Captured, CaptureResponse::class);
    }

    /**
     * @param array<string, mixed> $raw
     * @template T of CancelResponse|RefundResponse|PartialRefundResponse|CaptureResponse
     * @param class-string<T> $class
     * @return T
     */
    private static function map(array $raw, string $orderId, TransactionStatus $successStatus, string $class): \OmniPayment\Models\Response\PaymentResponse
    {
        $success = VakifKatilimXml::responseCode($raw) === '00';
        $vpos = is_array($raw['VPosMessage'] ?? null) ? $raw['VPosMessage'] : [];

        return new $class(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: VakifKatilimXml::stringOrNull($raw['Stan'] ?? null),
            orderId: VakifKatilimXml::stringOrNull($vpos['MerchantOrderId'] ?? null)
                ?? VakifKatilimXml::stringOrNull($raw['MerchantOrderId'] ?? null)
                ?? $orderId,
            authCode: VakifKatilimXml::stringOrNull($raw['ProvisionNumber'] ?? null),
            rrn: VakifKatilimXml::stringOrNull($raw['RRN'] ?? null),
            resultCode: VakifKatilimXml::responseCode($raw),
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }
}
