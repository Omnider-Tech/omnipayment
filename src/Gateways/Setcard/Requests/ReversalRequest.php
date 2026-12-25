<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Models\Request\ReversalRequest as ReversalRequestModel;
use OmniPayment\Support\Hash\SetcardHash;

final class ReversalRequest
{
    /**
     * @return array<string, string>
     */
    public static function reversal(
        ReversalRequestModel $request,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        $reference = trim($request->referenceTransactionId);
        $orderId = trim((string) $request->orderId);

        if ($reference === '') {
            throw new ReversalException('referenceTransactionId is required for Setcard reversal.');
        }

        if ($orderId === '') {
            throw new ReversalException('orderId is required for Setcard reversal.');
        }

        return [
            'ReferenceNumber' => $reference,
            'OrderId' => $orderId,
            'Hash' => $hash->generateFrom([$reference, $orderId, $storeKey]),
        ];
    }
}
