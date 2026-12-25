<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetIds;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\RefundRequest as RefundRequestModel;
use OmniPayment\Support\Hash\MultinetHash;

final class RefundRequest
{
    /**
     * @return array{type: int, refNo: string, orderId: ?string}
     */
    public static function reference(string $referenceTransactionId, ?string $orderId): array
    {
        $order = trim((string) $orderId);
        $reference = trim($referenceTransactionId);

        if ($order !== '') {
            return ['type' => 1, 'refNo' => $order, 'orderId' => $order];
        }

        if ($reference === '') {
            throw new RefundException('orderId or referenceTransactionId is required for Multinet refund.');
        }

        $type = MultinetIds::looksLikeClientRef($reference) ? 1 : 2;

        return [
            'type' => $type,
            'refNo' => $reference,
            'orderId' => $type === 1 ? $reference : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(
        string $userToken,
        string $account,
        string $terminalId,
        string $saltKey,
        string $reason,
        int $referenceType,
        string $referenceNo,
        string $refundAmount,
        string $description,
        MultinetHash $hash,
        ?string $requestId = null,
        ?string $rollbackClientRefNo = null,
    ): array {
        $requestId ??= MultinetIds::uuid();
        $rollbackClientRefNo ??= MultinetIds::uuid();

        return [
            'appToken' => $userToken,
            'languageCode' => 'tr-TR',
            'requestId' => $requestId,
            'sign' => $hash->generateFrom([
                $saltKey,
                $account,
                $terminalId,
                $rollbackClientRefNo,
                $reason,
                $requestId,
            ]),
            'account' => $account,
            'terminalId' => $terminalId,
            'rollbackClientRefNo' => $rollbackClientRefNo,
            'reason' => $reason,
            'referenceToRollback' => [
                'type' => $referenceType,
                'refNo' => $referenceNo,
            ],
            'description' => $description,
            'refundAmount' => $refundAmount,
        ];
    }

    public static function assertTry(string $currency): void
    {
        if (strtoupper($currency) !== 'TRY') {
            throw new RefundException('Multinet refunds support TRY only.');
        }
    }

    public static function fullRefundAmount(): string
    {
        return MultinetAmount::format(0);
    }

    public static function partialAmount(PartialRefundRequest $request): string
    {
        self::assertTry($request->currency);
        if ($request->amount <= 0) {
            throw new RefundException('Multinet partial refund amount must be greater than 0.');
        }

        return MultinetAmount::format($request->amount);
    }

    public static function assertFullAmount(?int $amount, ?int $saleAmount): void
    {
        if ($amount === null) {
            return;
        }

        if ($amount <= 0) {
            throw new RefundException('Multinet refund amount must be greater than 0.');
        }

        if ($saleAmount !== null && $amount !== $saleAmount) {
            throw new RefundException('Multinet refund() is for the full sale amount; use partialRefund() for a partial amount.');
        }
    }

    public static function assertRefundRequest(RefundRequestModel $request): void
    {
        self::assertTry($request->currency);
    }
}
