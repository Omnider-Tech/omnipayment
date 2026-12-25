<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Multinet\Requests\CallbackRequest;
use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\TransactionStatus;

final class CallbackResponse
{
    public static function fromCallback(
        CallbackRequest $callback,
        string $orderId,
        int $amount,
        ?QueryResponse $query = null,
    ): PaymentResponse {
        if ($query !== null) {
            self::assertQuery($callback, $query, $orderId, $amount);
        }

        $transactionId = $callback->transferServerRefNo !== ''
            ? $callback->transferServerRefNo
            : self::queryServerRef($query);

        if ($query !== null && $query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: $transactionId,
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: $query->resultCode ?? $callback->resultCode,
                resultDetail: $query->resultDetail ?? $callback->resultMessage,
                raw: [
                    'callback' => $callback->raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                    'requestId' => $callback->requestId,
                    'issuerProductId' => $callback->issuerProductId,
                    'isFiscal' => $callback->isFiscal,
                    'sourceAccountNumberToDisplay' => $callback->sourceAccountNumberToDisplay,
                ],
            );
        }

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: $transactionId,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: $callback->resultCode !== '' ? $callback->resultCode : ($query?->resultCode),
            resultDetail: $callback->resultMessage ?? $query?->resultDetail,
            raw: [
                'callback' => $callback->raw,
                'query' => $query?->raw,
                'amount' => $amount,
                'requestId' => $callback->requestId,
                'issuerProductId' => $callback->issuerProductId,
                'isFiscal' => $callback->isFiscal,
                'sourceAccountNumberToDisplay' => $callback->sourceAccountNumberToDisplay,
            ],
        );
    }

    public static function fromQuery(QueryResponse $query, string $orderId, int $amount): PaymentResponse
    {
        if ($query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: self::queryServerRef($query),
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: [
                    'query' => $query->raw,
                    'amount' => $amount,
                ],
            );
        }

        if (!$query->success) {
            throw new VerificationException(
                $query->resultDetail ?: 'Multinet query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertAmount($query, $amount);
        self::assertClientRef($query, $orderId);

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: self::queryServerRef($query),
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: [
                'query' => $query->raw,
                'amount' => $amount,
            ],
        );
    }

    private static function assertQuery(
        CallbackRequest $callback,
        QueryResponse $query,
        string $orderId,
        int $amount,
    ): void {
        if ($query->pending) {
            return;
        }

        if (!$query->success) {
            throw new VerificationException(
                $query->resultDetail ?: 'Multinet query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertAmount($query, $amount);
        self::assertClientRef($query, $orderId);

        $queryServerRef = self::queryServerRef($query);
        if (
            $queryServerRef !== null
            && $callback->transferServerRefNo !== ''
            && !hash_equals($callback->transferServerRefNo, $queryServerRef)
        ) {
            throw new VerificationException('Multinet callback transferServerRefNo does not match query.', $query->raw);
        }
    }

    private static function assertAmount(QueryResponse $query, int $amount): void
    {
        $result = MultinetJson::result($query->raw);
        $queryAmount = MultinetAmount::toMinor(MultinetJson::stringOrNull(MultinetJson::get($result, 'Amount')));
        if ($queryAmount !== null && abs($queryAmount) !== $amount) {
            throw new VerificationException('Multinet query amount does not match.', $query->raw);
        }
    }

    private static function assertClientRef(QueryResponse $query, string $orderId): void
    {
        $result = MultinetJson::result($query->raw);
        $clientRef = MultinetJson::stringOrNull(MultinetJson::get($result, 'ClientRequestRefNo'));
        if ($clientRef !== null && !hash_equals($orderId, $clientRef)) {
            throw new VerificationException('Multinet query ClientRequestRefNo does not match.', $query->raw);
        }
    }

    private static function queryServerRef(?QueryResponse $query): ?string
    {
        if ($query === null) {
            return null;
        }

        $transactionId = $query->transactions[0]['transactionid'] ?? null;
        if (!is_string($transactionId) || trim($transactionId) === '') {
            return null;
        }

        return trim($transactionId);
    }
}
