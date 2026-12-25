<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\QueryException;
use OmniPayment\Models\Request\QueryDetailedRequest as QueryDetailedRequestModel;
use OmniPayment\Support\Hash\SetcardHash;

final class QueryDetailedRequest
{
    /**
     * @return array<string, string>
     */
    public static function orderQueryDetailed(
        QueryDetailedRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for Setcard OrderQueryDetailed.');
        }

        return [
            'Merchantid' => $merchantId,
            'Terminalid' => $terminalId,
            'Orderid' => $orderId,
            'Hash' => $hash->generateFrom([$merchantId, $terminalId, $orderId, $storeKey]),
        ];
    }
}
