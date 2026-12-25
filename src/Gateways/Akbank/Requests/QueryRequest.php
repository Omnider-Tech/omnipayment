<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Exceptions\QueryException;
use OmniPayment\Models\Request\QueryRequest as QueryRequestModel;

final class QueryRequest
{
    public static function orderId(QueryRequestModel $request): string
    {
        $orderId = trim((string) ($request->orderId ?? ''));
        if ($orderId !== '') {
            return $orderId;
        }

        $transactionId = trim($request->transactionId);
        if ($transactionId === '') {
            throw new QueryException('orderId is required for Akbank query.');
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
            '1010',
            $orderId,
            $subMerchantId,
        );
    }
}
