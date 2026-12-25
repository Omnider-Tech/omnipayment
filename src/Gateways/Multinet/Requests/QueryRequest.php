<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Exceptions\QueryException;
use OmniPayment\Gateways\Multinet\Support\MultinetIds;
use OmniPayment\Models\Request\QueryRequest as QueryRequestModel;

final class QueryRequest
{
    /**
     * @return array{type: int, refNo: string, orderId: ?string}
     */
    public static function reference(QueryRequestModel $request): array
    {
        $orderId = trim((string) ($request->orderId ?? ''));
        $transactionId = trim($request->transactionId);

        if ($orderId !== '') {
            return ['type' => 1, 'refNo' => $orderId, 'orderId' => $orderId];
        }

        if ($transactionId === '') {
            throw new QueryException('orderId or transactionId is required for Multinet query.');
        }

        $type = MultinetIds::looksLikeClientRef($transactionId) ? 1 : 2;

        return [
            'type' => $type,
            'refNo' => $transactionId,
            'orderId' => $type === 1 ? $transactionId : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(
        string $userToken,
        string $merchantId,
        string $terminalId,
        int $type,
        string $refNo,
    ): array {
        return [
            'appToken' => $userToken,
            'languageCode' => 'tr-TR',
            'requestId' => MultinetIds::uuid(),
            'merchantId' => $merchantId,
            'terminalId' => $terminalId,
            'transferReference' => [
                'type' => $type,
                'refNo' => $refNo,
            ],
        ];
    }
}
