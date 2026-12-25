<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Responses;

use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, ?string $orderId): QueryResponseModel
    {
        $result = MultinetJson::result($raw);
        $code = MultinetJson::resultCode($raw);
        $detail = MultinetJson::resultMessage($raw);
        $serverRef = MultinetJson::stringOrNull(MultinetJson::get($result, 'ServerRefNo'));
        $clientRef = MultinetJson::stringOrNull(MultinetJson::get($result, 'ClientRequestRefNo')) ?? $orderId;
        $amount = MultinetAmount::toMinor(MultinetJson::stringOrNull(MultinetJson::get($result, 'Amount')));
        $state = self::intOrNull(MultinetJson::get($result, 'State'));
        $process = self::intOrNull(MultinetJson::get($result, 'Process'));
        $cancelable = MultinetJson::flag(MultinetJson::get($result, 'Cancelable'));
        $refundable = MultinetJson::flag(MultinetJson::get($result, 'IsRefundable'));

        $paid = $code === '0' && $state === 1 && $process === 1;
        $pending = $code === '65510' || $code === '22161';
        $status = match (true) {
            $paid => 'paid',
            $pending => 'pending',
            $code === '0' && $process === 2 => 'cancelled',
            $code === '0' && $process === 3 => 'refunded',
            default => 'failed',
        };

        return new QueryResponseModel(
            success: $paid,
            resultCode: $code !== '' ? $code : null,
            resultDetail: $detail,
            transactions: [[
                'orderId' => $clientRef,
                'transactionid' => $serverRef,
                'amount' => $amount,
                'state' => $state,
                'process' => $process,
                'cancelable' => $cancelable,
                'isRefundable' => $refundable,
            ]],
            raw: $raw,
            pending: $pending,
            status: $status,
        );
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
