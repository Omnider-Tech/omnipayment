<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Responses;

use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Models\Response\ReversalResponse as ReversalResponseModel;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\MultinetHash;

final class ReversalResponse
{
    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $request
     */
    public static function fromRollback(
        array $raw,
        array $request,
        ?string $orderId,
        string $saltKey,
        MultinetHash $hash,
    ): ReversalResponseModel {
        RefundResponse::assertReady($raw, $request, $saltKey, $hash, ReversalException::class);

        $success = MultinetJson::succeeded($raw);

        return new ReversalResponseModel(
            success: $success,
            status: $success ? TransactionStatus::Reversed : TransactionStatus::Failed,
            transactionId: RefundResponse::serverRef($raw),
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: MultinetJson::resultCode($raw) !== '' ? MultinetJson::resultCode($raw) : null,
            resultDetail: MultinetJson::resultMessage($raw),
            raw: $raw,
        );
    }
}
