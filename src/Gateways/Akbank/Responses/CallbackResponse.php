<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Akbank\Requests\CallbackRequest;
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
                transactionId: $callback->rrn ?? QueryResponse::transactionId($query),
                orderId: $orderId,
                authCode: $callback->authCode,
                rrn: $callback->rrn,
                resultCode: $query->resultCode ?? $callback->responseCode,
                resultDetail: $query->resultDetail ?? $callback->resultDetail(),
                raw: [
                    'callback' => $callback->raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                    'mdStatus' => $callback->mdStatus,
                    'maskedCardNumber' => $callback->maskedCardNumber,
                ],
                installment: $callback->installment,
            );
        }

        if (!$query->success) {
            throw new VerificationException(
                $query->resultDetail ?: 'Akbank query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertQueryAmount($query, $amount);

        $rrn = $callback->rrn ?? QueryResponse::transactionId($query);

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: $rrn,
            orderId: $orderId,
            authCode: $callback->authCode,
            rrn: $rrn,
            resultCode: $callback->responseCode,
            resultDetail: $callback->resultDetail(),
            raw: [
                'callback' => $callback->raw,
                'query' => $query->raw,
                'amount' => $amount,
                'mdStatus' => $callback->mdStatus,
                'maskedCardNumber' => $callback->maskedCardNumber,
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
                rrn: QueryResponse::transactionId($query),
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
                $query->resultDetail ?: 'Akbank query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertQueryAmount($query, $amount);
        $rrn = QueryResponse::transactionId($query);

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: $rrn,
            orderId: $orderId,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: $rrn,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: [
                'query' => $query->raw,
                'amount' => $amount,
            ],
            installment: is_int($query->transactions[0]['installment'] ?? null) ? $query->transactions[0]['installment'] : 1,
        );
    }

    public static function failed(CallbackRequest $callback, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: false,
            status: TransactionStatus::Failed,
            transactionId: $callback->rrn,
            orderId: $orderId,
            authCode: $callback->authCode,
            rrn: $callback->rrn,
            resultCode: $callback->responseCode !== '' ? $callback->responseCode : $callback->hostResponseCode,
            resultDetail: $callback->resultDetail(),
            raw: [
                'callback' => $callback->raw,
                'mdStatus' => $callback->mdStatus,
                'maskedCardNumber' => $callback->maskedCardNumber,
            ],
            installment: $callback->installment,
        );
    }

    private static function assertQueryAmount(QueryResponseModel $query, int $amount): void
    {
        $saleAmount = QueryResponse::saleAmount($query);
        if ($saleAmount !== null && $saleAmount !== $amount) {
            throw new VerificationException('Akbank query amount does not match.', $query->raw);
        }
    }
}
