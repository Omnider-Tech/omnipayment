<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Responses;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\RefundResponse as RefundResponseModel;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\MultinetHash;

final class RefundResponse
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
        TransactionStatus $successStatus,
    ): RefundResponseModel {
        self::assertReady($raw, $request, $saltKey, $hash, RefundException::class);

        $success = MultinetJson::succeeded($raw);

        return new RefundResponseModel(
            success: $success,
            status: $success ? $successStatus : TransactionStatus::Failed,
            transactionId: self::serverRef($raw),
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: MultinetJson::resultCode($raw) !== '' ? MultinetJson::resultCode($raw) : null,
            resultDetail: MultinetJson::resultMessage($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $request
     */
    public static function fromPartial(
        array $raw,
        array $request,
        ?string $orderId,
        string $saltKey,
        MultinetHash $hash,
    ): PartialRefundResponse {
        self::assertReady($raw, $request, $saltKey, $hash, RefundException::class);

        $success = MultinetJson::succeeded($raw);

        return new PartialRefundResponse(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: self::serverRef($raw),
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: MultinetJson::resultCode($raw) !== '' ? MultinetJson::resultCode($raw) : null,
            resultDetail: MultinetJson::resultMessage($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $request
     * @param class-string<GatewayException> $failureClass
     */
    public static function assertReady(
        array $raw,
        array $request,
        string $saltKey,
        MultinetHash $hash,
        string $failureClass,
    ): void {
        $result = MultinetJson::result($raw);
        $callAgain = MultinetJson::flag(MultinetJson::get($result, 'CallAgain') ?? MultinetJson::get($raw, 'CallAgain'));
        $commands = MultinetJson::get($result, 'Commands') ?? MultinetJson::get($raw, 'Commands');
        if ($callAgain && $commands !== null && $commands !== [] && $commands !== '') {
            throw new $failureClass('Multinet rollback asked the terminal to retry; online 3D does not complete this path.', $raw);
        }

        if (!MultinetJson::succeeded($raw)) {
            return;
        }

        $serverRef = self::serverRef($raw) ?? '';
        $sign = MultinetJson::stringOrNull(MultinetJson::get($result, 'Sign') ?? MultinetJson::get($raw, 'Sign')) ?? '';
        $requestId = MultinetJson::stringOrNull($request['requestId'] ?? null) ?? '';

        if ($serverRef === '' || $sign === '' || $requestId === '') {
            throw new $failureClass('Multinet rollback signature fields are missing.', $raw);
        }

        $expected = $hash->generateFrom([$saltKey, $serverRef, $requestId]);
        $actual = $hash->normalizeResponseSign($sign);
        if (!hash_equals($expected, $actual)) {
            throw new $failureClass('Multinet rollback signature verification failed.', $raw);
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function serverRef(array $raw): ?string
    {
        return MultinetJson::stringOrNull(MultinetJson::get(MultinetJson::result($raw), 'RollbackServerRefNo'));
    }
}
