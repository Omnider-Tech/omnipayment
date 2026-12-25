<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\RecurringQueryResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;
use OmniPayment\Support\Currency;

final class RecurringResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function query(array $raw): RecurringQueryResponse
    {
        $payload = self::unwrap($raw, 'SearchBatchTransactionSumResult');
        [$success, $code, $detail] = self::status($payload);
        $items = [];
        $wrapper = $payload['InstallmentItemDetails']['InstallmentItemDetail'] ?? $payload['InstallmentItemDetails'] ?? [];

        foreach (self::itemList($wrapper) as $item) {
            unset($item['Pan'], $item['NewPanInformation']);
            $items[] = $item;
        }

        $total = $payload['TotalAmount'] ?? '0';

        return new RecurringQueryResponse(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            batchOrderId: self::stringOrNull($payload['BatchOrderId'] ?? null),
            totalAmount: is_array($total) ? 0 : Currency::toMinor(trim((string) $total)),
            items: $items,
            raw: $payload,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function update(array $raw): RecurringUpdateResponse
    {
        $payload = self::unwrap($raw, 'EditMerchantBatchTransactionSumResult');
        unset($payload['NewPanInformation'], $payload['Pan']);
        [$success, $code, $detail] = self::status($payload);

        return new RecurringUpdateResponse(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            batchOrderId: self::stringOrNull($payload['BatchOrderId'] ?? null),
            raw: $payload,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function unwrap(array $raw, string $key): array
    {
        return isset($raw[$key]) && is_array($raw[$key]) ? $raw[$key] : $raw;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{0: bool, 1: ?string, 2: ?string}
     */
    private static function status(array $raw): array
    {
        $info = isset($raw['ResponseInfo']) && is_array($raw['ResponseInfo']) ? $raw['ResponseInfo'] : $raw;
        $code = self::stringOrNull($info['ResponseCode'] ?? $raw['ResponseCode'] ?? null);
        $status = self::stringOrNull($info['Status'] ?? $raw['Status'] ?? null);
        $detail = self::stringOrNull($info['ResponseMessage'] ?? $raw['ResponseMessage'] ?? null);

        return [$code === '0000' || $status === 'Success', $code, $detail];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function itemList(mixed $items): array
    {
        if (!is_array($items) || $items === []) {
            return [];
        }

        if (isset($items['Date']) || isset($items['Amount']) || isset($items['BatchTransactionSumStatus'])) {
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

        return trim((string) $value);
    }
}
