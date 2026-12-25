<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Exceptions\CancelException;
use OmniPayment\Models\Request\CancelRequest as CancelRequestModel;

final class CancelRequest
{
    public static function orderId(CancelRequestModel $request): string
    {
        $orderId = trim($request->referenceTransactionId);
        if ($orderId !== '') {
            return $orderId;
        }

        $transactionId = trim((string) ($request->transactionId ?? ''));
        if ($transactionId === '') {
            throw new CancelException('orderId is required for Akbank cancel.');
        }

        return $transactionId;
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(
        string $merchantSafeId,
        string $terminalSafeId,
        string $orderId,
        ?string $subMerchantId = null,
    ): array {
        return ApiRequest::payload(
            $merchantSafeId,
            $terminalSafeId,
            '1003',
            $orderId,
            $subMerchantId,
        );
    }
}
