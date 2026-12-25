<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Setcard\Requests\CallbackRequest;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\SetcardHash;

final class CallbackResponse
{
    public static function assertApprovedHash(
        CallbackRequest $callback,
        string $merchantId,
        string $terminalId,
        string $storeKey,
        SetcardHash $hash,
    ): void {
        if ($callback->response !== 'Approved') {
            throw new VerificationException(
                $callback->errorMessage ?: 'Setcard payment form callback was not approved.',
                $callback->raw,
            );
        }

        if ($callback->hash === '' || $callback->transactionId === '' || $callback->transactionDate === '') {
            throw new VerificationException('Setcard callback hash fields are missing.', $callback->raw);
        }

        $expected = $hash->generateFrom([
            $merchantId,
            $terminalId,
            'Approved',
            $callback->orderId,
            $callback->transactionId,
            $callback->transactionDate,
            $storeKey,
        ]);

        if (!hash_equals($expected, $callback->hash)) {
            throw new VerificationException('Setcard callback hash verification failed.', $callback->raw);
        }
    }

    public static function fromQuery(
        CallbackRequest $callback,
        QueryResponse $query,
        int $amount,
    ): PaymentResponse {
        $transactionId = self::queryTransactionId($query) ?? ($callback->transactionId !== '' ? $callback->transactionId : null);

        if ($query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: $transactionId,
                orderId: $callback->orderId,
                authCode: null,
                rrn: null,
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: [
                    'callback' => $callback->raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                ],
            );
        }

        if (!$query->success) {
            throw new VerificationException($query->resultDetail ?: 'Setcard OrderQuery did not approve the payment.', $query->raw);
        }

        $queryTransactionId = self::queryTransactionId($query);
        if ($queryTransactionId !== null && $callback->transactionId !== '' && !hash_equals($callback->transactionId, $queryTransactionId)) {
            throw new VerificationException('Setcard callback transactionid does not match OrderQuery.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: $queryTransactionId ?? $transactionId,
            orderId: $callback->orderId,
            authCode: null,
            rrn: null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: [
                'callback' => $callback->raw,
                'query' => $query->raw,
                'amount' => $amount,
            ],
        );
    }

    private static function queryTransactionId(QueryResponse $query): ?string
    {
        $transactionId = $query->transactions[0]['transactionid'] ?? null;
        if (!is_string($transactionId) || trim($transactionId) === '') {
            return null;
        }

        return trim($transactionId);
    }
}
