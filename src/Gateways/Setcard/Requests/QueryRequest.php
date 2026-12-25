<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\QueryException;
use OmniPayment\Models\Request\QueryRequest as QueryRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\SetcardHash;

final class QueryRequest
{
    /**
     * @return array<string, string>
     */
    public static function orderQuery(
        QueryRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        $orderId = trim((string) ($request->orderId ?? ''));
        if ($orderId === '') {
            throw new QueryException('orderId is required for Setcard OrderQuery.');
        }

        if ($request->amount === null || $request->amount <= 0) {
            throw new QueryException('amount is required for Setcard OrderQuery.');
        }

        $amount = Currency::toDecimal($request->amount);

        return [
            'merchantid' => $merchantId,
            'terminalid' => $terminalId,
            'orderid' => $orderId,
            'amount' => $amount,
            'hash' => $hash->generateFrom([$merchantId, $terminalId, $orderId, $amount, $storeKey]),
        ];
    }
}
