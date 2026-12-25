<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Garanti\Requests\CallbackRequest;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;
use OmniPayment\Models\Response\TransactionStatus;

final class CallbackResponse
{
    public static function fromCallback(
        CallbackRequest $callback,
        string $orderId,
        int $amount,
        QueryResponseModel $query,
    ): PaymentResponse {
        if ($query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: $callback->transactionId ?? QueryResponse::transactionId($query),
                orderId: $orderId,
                authCode: $callback->authCode,
                rrn: $callback->hostRefNum ?? QueryResponse::transactionId($query),
                resultCode: $query->resultCode ?? $callback->procReturnCode,
                resultDetail: $query->resultDetail ?? $callback->errorMessage,
                raw: [
                    'callback' => $callback->raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                    'mdStatus' => $callback->mdStatus,
                    'maskedPan' => $callback->maskedPan,
                ],
                installment: $callback->installment,
            );
        }

        $authorized = $query->status === 'authorized' || $callback->isPreAuth();
        if (!$query->success && !$authorized) {
            throw new VerificationException(
                $query->resultDetail ?: 'Garanti query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertQueryAmount($query, $amount);

        return new PaymentResponse(
            success: true,
            status: $authorized && !$query->success ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: $callback->transactionId ?? QueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: $callback->authCode ?? (is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null),
            rrn: $callback->hostRefNum ?? QueryResponse::transactionId($query),
            resultCode: $callback->procReturnCode,
            resultDetail: $callback->errorMessage,
            raw: [
                'callback' => $callback->raw,
                'query' => $query->raw,
                'amount' => $amount,
                'mdStatus' => $callback->mdStatus,
                'maskedPan' => $callback->maskedPan,
            ],
            installment: $callback->installment,
        );
    }

    public static function fromQuery(QueryResponseModel $query, string $orderId, int $amount): PaymentResponse
    {
        if ($query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: QueryResponse::transactionId($query),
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

        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException(
                $query->resultDetail ?: 'Garanti query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertQueryAmount($query, $amount);

        return new PaymentResponse(
            success: true,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: QueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: [
                'query' => $query->raw,
                'amount' => $amount,
            ],
        );
    }

    public static function failed(CallbackRequest $callback, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: false,
            status: TransactionStatus::Failed,
            transactionId: $callback->transactionId,
            orderId: $orderId,
            authCode: $callback->authCode,
            rrn: $callback->hostRefNum,
            resultCode: $callback->procReturnCode !== '' ? $callback->procReturnCode : null,
            resultDetail: $callback->errorMessage,
            raw: [
                'callback' => $callback->raw,
                'mdStatus' => $callback->mdStatus,
                'maskedPan' => $callback->maskedPan,
            ],
            installment: $callback->installment,
        );
    }

    private static function assertQueryAmount(QueryResponseModel $query, int $amount): void
    {
        $queryAmount = QueryResponse::amount($query);
        if ($queryAmount !== null && $queryAmount !== $amount) {
            throw new VerificationException('Garanti query amount does not match.', $query->raw);
        }
    }
}
