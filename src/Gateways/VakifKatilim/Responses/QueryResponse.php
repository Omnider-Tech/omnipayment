<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;

final class QueryResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw, string $orderId): QueryResponseModel
    {
        $contracts = VakifKatilimXml::orderContracts($raw);
        if (count($contracts) > 1) {
            return self::fromContracts($raw, $contracts, $orderId);
        }

        $contract = $contracts[0] ?? VakifKatilimXml::orderContract($raw);
        $code = VakifKatilimXml::stringOrNull($contract['ResponseCode'] ?? null)
            ?? VakifKatilimXml::responseCode($raw);
        $orderStatus = (int) ($contract['LastOrderStatus'] ?? $contract['OrderStatus'] ?? 0);
        $transactionStatus = (int) ($contract['TransactionStatus'] ?? 0);
        $amount = VakifKatilimXml::amountToMinor($contract['FirstAmount'] ?? $contract['Amount'] ?? $contract['FECAmount'] ?? null);
        $drawback = VakifKatilimXml::amountToMinor($contract['DrawbackAmount'] ?? null) ?? 0;
        $cancelled = VakifKatilimXml::amountToMinor($contract['CancelAmount'] ?? null) ?? 0;
        $remaining = $amount !== null ? max(0, $amount - $drawback - $cancelled) : null;

        $status = match (true) {
            $orderStatus === 6 => 'cancelled',
            $orderStatus === 4 || $orderStatus === 5 => 'refunded',
            $orderStatus === 2 => 'authorized',
            $transactionStatus === 2 => 'failed',
            $code === '00' => 'paid',
            $code !== null && $code !== '00' => 'failed',
            default => 'pending',
        };

        return new QueryResponseModel(
            success: $status === 'paid',
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($contract['ResponseExplain'] ?? null)
                ?? VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            transactions: [[
                'orderId' => VakifKatilimXml::stringOrNull($contract['MerchantOrderId'] ?? null) ?? $orderId,
                'transactionid' => VakifKatilimXml::stringOrNull($contract['Stan'] ?? null)
                    ?? VakifKatilimXml::stringOrNull($contract['OrderId'] ?? null),
                'amount' => $amount,
                'remainingAmount' => $remaining,
                'txnType' => VakifKatilimXml::stringOrNull($contract['TransactionType'] ?? null),
                'txnResult' => $orderStatus > 0 ? (string) $orderStatus : null,
                'authCode' => VakifKatilimXml::stringOrNull($contract['ProvNumber'] ?? $contract['ProvisionNumber'] ?? null),
                'hostRefNum' => VakifKatilimXml::stringOrNull($contract['RRN'] ?? null),
                'remoteOrderId' => VakifKatilimXml::stringOrNull($contract['OrderId'] ?? null),
            ]],
            raw: $raw,
            pending: $status === 'pending',
            status: $status,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @param list<array<string, mixed>> $contracts
     */
    public static function fromContracts(array $raw, array $contracts, string $orderId): QueryResponseModel
    {
        $transactions = [];
        foreach ($contracts as $contract) {
            $item = self::fromRaw(['VPosOrderData' => ['OrderContract' => $contract], 'ResponseCode' => $raw['ResponseCode'] ?? null, 'ResponseMessage' => $raw['ResponseMessage'] ?? null], $orderId);
            $transactions[] = $item->transactions[0];
        }

        $code = VakifKatilimXml::responseCode($raw);

        return new QueryResponseModel(
            success: $code === '00',
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            transactions: $transactions,
            raw: $raw,
            pending: false,
            status: $code === '00' ? 'paid' : 'failed',
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromHistory(array $raw, string $orderId): QueryDetailedResponse
    {
        $contracts = VakifKatilimXml::orderContracts($raw);
        if ($contracts === []) {
            $single = VakifKatilimXml::orderContract($raw);
            if ($single !== []) {
                $contracts = [$single];
            }
        }

        $saleAmount = null;
        $refundTotal = 0;
        $refunds = [];
        $status = 'failed';
        $code = VakifKatilimXml::responseCode($raw);
        $detail = VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null);

        foreach ($contracts as $contract) {
            $orderStatus = (int) ($contract['LastOrderStatus'] ?? $contract['OrderStatus'] ?? 0);
            $amount = VakifKatilimXml::amountToMinor($contract['FirstAmount'] ?? $contract['Amount'] ?? $contract['FECAmount'] ?? null);
            $drawback = VakifKatilimXml::amountToMinor($contract['DrawbackAmount'] ?? null) ?? 0;
            $cancelled = VakifKatilimXml::amountToMinor($contract['CancelAmount'] ?? null) ?? 0;
            $detail = VakifKatilimXml::stringOrNull($contract['ResponseExplain'] ?? null) ?? $detail;
            $code = VakifKatilimXml::stringOrNull($contract['ResponseCode'] ?? null) ?? $code;

            if ($orderStatus === 6 || $cancelled > 0) {
                $status = 'cancelled';
            } elseif ($orderStatus === 4 || $orderStatus === 5 || $drawback > 0) {
                $refundAmount = $drawback > 0 ? $drawback : $amount;
                $refundTotal += $refundAmount ?? 0;
                $refunds[] = [
                    'referenceNumber' => VakifKatilimXml::stringOrNull($contract['Stan'] ?? $contract['OrderId'] ?? $contract['ProvNumber'] ?? null) ?? $orderId,
                    'amount' => $refundAmount,
                    'transactionDate' => VakifKatilimXml::stringOrNull($contract['OrderDate'] ?? $contract['TransactionDate'] ?? null),
                ];
                if ($status !== 'cancelled') {
                    $status = 'refunded';
                }
            } elseif ($orderStatus === 2) {
                $status = 'authorized';
                if ($saleAmount === null) {
                    $saleAmount = $amount;
                }
            } elseif ($code === '00' || $orderStatus === 1) {
                if ($status === 'failed') {
                    $status = 'paid';
                }
                if ($saleAmount === null) {
                    $saleAmount = $amount;
                }
            } elseif ($saleAmount === null && $amount !== null) {
                $saleAmount = $amount;
            }
        }

        if ($contracts === [] && $code === '00') {
            $status = 'paid';
        }

        $success = $status !== 'failed' || $code === '00';

        return new QueryDetailedResponse(
            success: $success,
            resultCode: $code,
            resultDetail: $detail,
            orderId: $orderId,
            status: $status,
            transactionAmount: $saleAmount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $saleAmount !== null ? $saleAmount - $refundTotal : null,
            refunds: $refunds,
            raw: $raw,
            pending: $status === 'pending',
        );
    }

    public static function amount(QueryResponseModel $query): ?int
    {
        $remaining = $query->transactions[0]['remainingAmount'] ?? null;
        if (is_int($remaining) && $remaining > 0) {
            return $remaining;
        }

        $amount = $query->transactions[0]['amount'] ?? null;

        return is_int($amount) ? $amount : null;
    }

    public static function remoteOrderId(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['remoteOrderId'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function transactionId(QueryResponseModel $query): ?string
    {
        $value = $query->transactions[0]['transactionid'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
