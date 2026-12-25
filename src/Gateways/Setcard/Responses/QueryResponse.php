<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromOrderQuery(array $raw, string $orderId): QueryResponseModel
    {
        $data = PaymentResponse::responseData($raw);
        $errorCode = self::code($raw['errorCode'] ?? $raw['ErrorCode'] ?? null);
        $innerCode = self::code($data['errorcode'] ?? $data['ErrorCode'] ?? null);
        $status = self::stringOrNull($data['orderstatus'] ?? $data['OrderStatus'] ?? null);
        $transactionId = self::stringOrNull($data['transactionid'] ?? $data['TransactionId'] ?? null);
        $detail = self::stringOrNull(
            $data['errormessage'] ?? $data['ErrorMessage'] ?? $raw['errorMessage'] ?? $raw['ErrorMessage'] ?? null,
        );

        $approved = $errorCode === '0' && $status === 'Approved';
        $pending = self::isPending($errorCode, $innerCode, $status);

        return new QueryResponseModel(
            success: $approved,
            resultCode: $innerCode !== '' ? $innerCode : ($errorCode !== '' ? $errorCode : null),
            resultDetail: $detail,
            transactions: [[
                'orderId' => $orderId,
                'orderstatus' => $status,
                'transactionid' => $transactionId,
                'errorcode' => $innerCode !== '' ? $innerCode : null,
                'errormessage' => $detail,
            ]],
            raw: $raw,
            pending: $pending,
            status: $approved ? 'paid' : ($pending ? 'pending' : 'failed'),
        );
    }

    public static function isPending(string $errorCode, string $innerCode, ?string $status): bool
    {
        if ($errorCode === 'PAY00001' || $innerCode === 'PAY00001') {
            return true;
        }

        return $errorCode === '0' && $status !== 'Approved' && $innerCode === '';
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
