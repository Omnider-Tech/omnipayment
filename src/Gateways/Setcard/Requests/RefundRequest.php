<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\RefundException;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\RefundRequest as RefundRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\SetcardHash;

final class RefundRequest
{
    /**
     * @return array<string, string>
     */
    public static function cancel(
        RefundRequestModel $request,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        [$reference, $orderId] = self::ids($request->referenceTransactionId, $request->orderId);

        if (strtoupper($request->currency) !== 'TRY') {
            throw new RefundException('Setcard refunds support TRY only.');
        }

        return [
            'ReferenceNumber' => $reference,
            'OrderId' => $orderId,
            'Hash' => $hash->generateFrom([$reference, $orderId, $storeKey]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function partialCancel(
        PartialRefundRequest $request,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        [$reference, $orderId] = self::ids($request->referenceTransactionId, $request->orderId);

        if (strtoupper($request->currency) !== 'TRY') {
            throw new RefundException('Setcard refunds support TRY only.');
        }

        if ($request->amount <= 0) {
            throw new RefundException('Setcard partial refund amount must be greater than 0.');
        }

        $amount = Currency::toDecimal($request->amount);

        return [
            'ReferenceNumber' => $reference,
            'OrderId' => $orderId,
            'Hash' => $hash->generateFrom([$reference, $orderId, $amount, $storeKey]),
            'Amount' => $amount,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function ids(string $referenceTransactionId, ?string $orderId): array
    {
        $reference = trim($referenceTransactionId);
        $order = trim((string) $orderId);

        if ($reference === '') {
            throw new RefundException('referenceTransactionId is required for Setcard refund.');
        }

        if ($order === '') {
            throw new RefundException('orderId is required for Setcard refund.');
        }

        return [$reference, $order];
    }
}
