<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Response\OpenBatchResponse;
use OmniPayment\Models\Response\SettlementDetailResponse;
use OmniPayment\Models\Response\SettlementResponse as SettlementResponseModel;
use OmniPayment\Models\Response\SettlementTotal;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class SettlementResponse
{
    /** @var list<string> */
    private const TYPES = ['Sale', 'Capture', 'Cancel', 'Refund', 'Auth', 'PointSale', 'VFTSale', 'Credit'];

    /**
     * @param array<string, mixed> $raw
     */
    public static function summary(array $raw): SettlementResponseModel
    {
        [$success, $code, $detail] = self::status($raw);

        return new SettlementResponseModel(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            totalCount: self::intValue($raw['TotalCount'] ?? 0),
            totals: self::totals($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function detail(array $raw, int $fallbackPageIndex, int $fallbackPageSize): SettlementDetailResponse
    {
        [$success, $code, $detail] = self::status($raw);
        $page = isset($raw['PagedResponseInfo']) && is_array($raw['PagedResponseInfo']) ? $raw['PagedResponseInfo'] : [];

        return new SettlementDetailResponse(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            pageIndex: self::intValue($page['PageIndex'] ?? $fallbackPageIndex),
            pageSize: self::intValue($page['PageSize'] ?? $fallbackPageSize),
            totalItemCount: self::intValue($page['TotalItemCount'] ?? 0),
            transactions: self::transactions($raw),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function openBatch(array $raw): OpenBatchResponse
    {
        [$success, $code, $detail] = self::status($raw);

        return new OpenBatchResponse(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            terminalId: self::stringOrNull($raw['HostTerminalId'] ?? null),
            batchNo: self::stringOrNull($raw['BatchNo'] ?? null),
            totalCount: self::intValue($raw['TotalCount'] ?? 0),
            totals: self::totals($raw),
            raw: $raw,
        );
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
     * @param array<string, mixed> $raw
     * @return list<SettlementTotal>
     */
    private static function totals(array $raw): array
    {
        $totals = [];

        foreach (self::TYPES as $type) {
            if (!isset($raw[$type]) || !is_array($raw[$type])) {
                continue;
            }

            $items = $raw[$type]['Items']['TotalItem'] ?? $raw[$type]['TotalItem'] ?? [];
            foreach (self::itemList($items) as $item) {
                $currencyCode = self::stringOrNull($item['CurrencyCode'] ?? null) ?? '949';
                $totals[] = new SettlementTotal(
                    type: $type,
                    count: self::intValue($item['TotalCount'] ?? 0),
                    amount: Currency::toMinor(trim((string) ($item['TotalAmount'] ?? '0'))),
                    currency: $currencyCode === '0' ? 'TRY' : VakifbankCurrency::alpha($currencyCode),
                );
            }
        }

        return $totals;
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function transactions(array $raw): array
    {
        $wrapper = $raw['TransactionSearchResultInfo'] ?? [];
        if (!is_array($wrapper) || $wrapper === []) {
            return [];
        }

        $items = $wrapper['PaymentTransactionInfo'] ?? $wrapper;
        $transactions = [];

        foreach (self::itemList($items) as $item) {
            unset($item['Pan'], $item['Cvv'], $item['CVV']);
            $transactions[] = $item;
        }

        return $transactions;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function itemList(mixed $items): array
    {
        if (!is_array($items) || $items === []) {
            return [];
        }

        if (isset($items['TotalCount']) || isset($items['TransactionId']) || isset($items['CurrencyAmount']) || isset($items['AuthCode'])) {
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

    private static function intValue(mixed $value): int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return 0;
        }

        return (int) trim((string) $value);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }
}
