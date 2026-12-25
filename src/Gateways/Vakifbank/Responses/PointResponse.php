<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\PointQueryResponse;
use OmniPayment\Support\Currency;

final class PointResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromSearch(array $raw): PointQueryResponse
    {
        $success = (($raw['ResultCode'] ?? '') === '0000');
        $total = $raw['TotalPoint'] ?? '0';

        return new PointQueryResponse(
            success: $success,
            totalPoint: is_array($total) ? 0 : Currency::toMinor((string) $total),
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
