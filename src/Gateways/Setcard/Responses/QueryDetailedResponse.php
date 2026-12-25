<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Models\Response\QueryDetailedResponse as QueryDetailedResponseModel;
use OmniPayment\Support\Currency;

final class QueryDetailedResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromOrderQueryDetailed(array $raw, string $orderId): QueryDetailedResponseModel
    {
        $data = PaymentResponse::responseData($raw);
        $errorCode = self::code($raw['errorCode'] ?? $raw['ErrorCode'] ?? null);
        $status = self::stringOrNull($data['TransactionStatus'] ?? $data['transactionStatus'] ?? null);
        $detail = self::stringOrNull(
            $data['TransactionStatusDetail'] ?? $data['transactionStatusDetail'] ?? $raw['errorMessage'] ?? $raw['ErrorMessage'] ?? null,
        );
        $pending = $errorCode === 'PAY00001';
        $approved = $errorCode === '0' && $status === 'Approved';
        $cancelled = $errorCode === '0' && $status === 'Cancelled';

        return new QueryDetailedResponseModel(
            success: $approved || $cancelled,
            resultCode: $errorCode !== '' ? $errorCode : null,
            resultDetail: $detail,
            orderId: $orderId,
            status: $approved ? 'paid' : ($cancelled ? 'cancelled' : ($pending ? 'pending' : 'failed')),
            transactionAmount: self::minor($data['TransactionAmount'] ?? $data['transactionAmount'] ?? null),
            refundTransactionAmount: self::minor($data['RefundTransactionAmount'] ?? $data['refundTransactionAmount'] ?? null),
            netTransactionAmount: self::minor($data['NetTransactionAmount'] ?? $data['netTransactionAmount'] ?? null),
            refunds: self::refunds($data['RefundTransactionList'] ?? $data['refundTransactionList'] ?? []),
            raw: $raw,
            pending: $pending,
        );
    }

    /**
     * @return list<array{referenceNumber: ?string, amount: ?int, transactionDate: ?string}>
     */
    private static function refunds(mixed $list): array
    {
        if (!is_array($list)) {
            return [];
        }

        $refunds = [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }

            $refunds[] = [
                'referenceNumber' => self::stringOrNull($item['referenceNumber'] ?? $item['ReferenceNumber'] ?? null),
                'amount' => self::minor($item['amount'] ?? $item['Amount'] ?? null),
                'transactionDate' => self::stringOrNull($item['transactionDate'] ?? $item['TransactionDate'] ?? null),
            ];
        }

        return $refunds;
    }

    private static function minor(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return Currency::toMinor(is_float($value) || is_int($value) ? number_format((float) $value, 2, '.', '') : trim((string) $value));
    }

    private static function code(mixed $value): string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }
}
