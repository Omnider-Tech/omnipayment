<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromSearch(array $raw): QueryResponseModel
    {
        $info = isset($raw['ResponseInfo']) && is_array($raw['ResponseInfo']) ? $raw['ResponseInfo'] : $raw;
        $resultCode = self::stringOrNull($info['ResponseCode'] ?? $raw['ResponseCode'] ?? $raw['ResultCode'] ?? null);
        $status = self::stringOrNull($info['Status'] ?? $raw['Response'] ?? null);
        $success = $resultCode === '0000' || $status === 'Success';

        return new QueryResponseModel(
            success: $success,
            resultCode: $resultCode,
            resultDetail: self::stringOrNull($info['ResponseMessage'] ?? $raw['ResponseMessage'] ?? $raw['ResultDetail'] ?? null),
            transactions: self::transactions($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function transactions(array $raw): array
    {
        $wrapper = $raw['TransactionSearchResultInfo'] ?? $raw['TransactionSearchResultInfoList']['TransactionSearchResultInfo'] ?? [];
        if (!is_array($wrapper) || $wrapper === []) {
            return [];
        }

        $items = $wrapper;
        if (isset($wrapper['TransactionSearchResultInfo'])) {
            $items = $wrapper['TransactionSearchResultInfo'];
        }

        if (isset($items['TransactionId']) || isset($items['OrderId']) || isset($items['HostTransactionId'])) {
            return [$items];
        }

        $transactions = [];
        if (!is_array($items)) {
            return [];
        }

        foreach ($items as $item) {
            if (is_array($item)) {
                $transactions[] = $item;
            }
        }

        return $transactions;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
