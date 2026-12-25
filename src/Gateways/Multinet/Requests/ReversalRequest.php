<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetIds;
use OmniPayment\Models\Request\ReversalRequest as ReversalRequestModel;
use OmniPayment\Support\Hash\MultinetHash;

final class ReversalRequest
{
    public static function clientRef(ReversalRequestModel $request): string
    {
        $orderId = trim((string) $request->orderId);
        if ($orderId !== '') {
            return $orderId;
        }

        $reference = trim($request->referenceTransactionId);
        if ($reference === '') {
            throw new ReversalException('orderId is required for Multinet reversal.');
        }

        if (!MultinetIds::looksLikeClientRef($reference)) {
            throw new ReversalException('Multinet reversal requires the client reference (transferClientRequestRefNo).');
        }

        return $reference;
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(
        string $userToken,
        string $account,
        string $terminalId,
        string $saltKey,
        string $clientRef,
        MultinetHash $hash,
    ): array {
        return RefundRequest::payload(
            $userToken,
            $account,
            $terminalId,
            $saltKey,
            '3',
            1,
            $clientRef,
            MultinetAmount::format(0),
            'reversal',
            $hash,
        );
    }
}
