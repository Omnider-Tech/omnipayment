<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\Requests\CallbackRequest;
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
                transactionId: $callback->stan ?? QueryResponse::transactionId($query),
                orderId: $orderId,
                authCode: $callback->authCode,
                rrn: $callback->rrn,
                resultCode: $query->resultCode ?? $callback->responseCode,
                resultDetail: $query->resultDetail ?? $callback->responseMessage,
                raw: [
                    'callback' => $callback->raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                ],
            );
        }

        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException(
                $query->resultDetail ?: 'Vakıf Katılım query did not approve the payment.',
                $query->raw,
            );
        }

        $queryAmount = QueryResponse::amount($query);
        if ($queryAmount !== null && $queryAmount !== $amount) {
            throw new VerificationException('Vakıf Katılım query amount does not match.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: $callback->stan ?? QueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: $callback->authCode,
            rrn: $callback->rrn,
            resultCode: $callback->responseCode,
            resultDetail: $callback->responseMessage,
            raw: [
                'callback' => $callback->raw,
                'query' => $query->raw,
                'amount' => $amount,
            ],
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
                raw: ['query' => $query->raw, 'amount' => $amount],
            );
        }

        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException(
                $query->resultDetail ?: 'Vakıf Katılım query did not approve the payment.',
                $query->raw,
            );
        }

        return new PaymentResponse(
            success: true,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: QueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: ['query' => $query->raw, 'amount' => $amount],
        );
    }

    public static function failed(CallbackRequest $callback, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: false,
            status: TransactionStatus::Failed,
            transactionId: $callback->stan,
            orderId: $orderId,
            authCode: $callback->authCode,
            rrn: $callback->rrn,
            resultCode: $callback->responseCode !== '' ? $callback->responseCode : null,
            resultDetail: $callback->responseMessage,
            raw: ['callback' => $callback->raw],
        );
    }
}
