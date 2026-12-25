<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\AgricultureLimitResponse;
use OmniPayment\Models\Response\AgriculturePlanResponse;
use OmniPayment\Support\Currency;

final class AgricultureResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function limits(array $raw): AgricultureLimitResponse
    {
        $success = (($raw['ResultCode'] ?? '') === '0000');
        $wrapper = $raw['LimitSearchResults']['LimitSearchResult'] ?? $raw['LimitSearchResults'] ?? [];
        $limits = [];

        foreach (self::itemList($wrapper) as $item) {
            $limits[] = [
                'type' => trim((string) ($item['type'] ?? '')),
                'limit' => Currency::toMinor((string) ($item['limit'] ?? '0')),
            ];
        }

        return new AgricultureLimitResponse(
            success: $success,
            limits: $limits,
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function plans(array $raw): AgriculturePlanResponse
    {
        $success = (($raw['ResultCode'] ?? '') === '0000');
        $wrapper = $raw['PlanSearchResults']['PlanSearchResult'] ?? $raw['PlanSearchResults'] ?? [];
        $plans = [];

        foreach (self::itemList($wrapper) as $item) {
            $plans[] = [
                'maturityPeriod' => (int) ($item['maturityPeriod'] ?? 0),
                'frequency' => (int) ($item['frequency'] ?? 0),
            ];
        }

        return new AgriculturePlanResponse(
            success: $success,
            plans: $plans,
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function itemList(mixed $items): array
    {
        if (!is_array($items) || $items === []) {
            return [];
        }

        if (isset($items['type']) || isset($items['limit']) || isset($items['maturityPeriod']) || isset($items['frequency'])) {
            return [$items];
        }

        $list = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
