<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\RefundResponse as RefundResponseModel;
use OmniPayment\Models\Response\TransactionStatus;

final class RefundResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromVpos(array $raw): RefundResponseModel
    {
        $base = PaymentResponse::fromVpos($raw, TransactionStatus::Refunded);

        return new RefundResponseModel(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function partial(array $raw): PartialRefundResponse
    {
        $base = self::fromVpos($raw);

        return new PartialRefundResponse(
            $base->success,
            $base->status,
            $base->transactionId,
            $base->orderId,
            $base->authCode,
            $base->rrn,
            $base->resultCode,
            $base->resultDetail,
            $base->raw,
        );
    }
}
