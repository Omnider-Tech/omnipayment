<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Iyzico\Requests\CallbackRequest;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse as QueryResponseModel;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\IyzicoHash;

final class CallbackResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function assertRetrieveSignature(array $raw, string $secretKey, IyzicoHash $hash): void
    {
        $signature = IyzicoJson::stringOrNull($raw['signature'] ?? null);
        if ($signature === null) {
            throw new VerificationException('iyzico checkout form signature is missing.', $raw);
        }

        $expected = $hash->responseSignature([
            IyzicoJson::stringOrNull($raw['paymentStatus'] ?? null) ?? '',
            IyzicoJson::stringOrNull($raw['paymentId'] ?? null) ?? '',
            IyzicoJson::stringOrNull($raw['currency'] ?? null) ?? '',
            IyzicoJson::stringOrNull($raw['basketId'] ?? null) ?? '',
            IyzicoJson::stringOrNull($raw['conversationId'] ?? null) ?? '',
            IyzicoJson::formatPrice($raw['paidPrice'] ?? ''),
            IyzicoJson::formatPrice($raw['price'] ?? ''),
            IyzicoJson::stringOrNull($raw['token'] ?? null) ?? '',
        ], $secretKey);

        if (!$hash->verify($expected, $signature)) {
            throw new VerificationException('iyzico checkout form signature is invalid.', $raw);
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRetrieve(
        CallbackRequest $callback,
        array $raw,
        string $orderId,
        int $amount,
        QueryResponseModel $query,
    ): PaymentResponse {
        $basketId = IyzicoJson::stringOrNull($raw['basketId'] ?? $raw['conversationId'] ?? null);
        if ($basketId !== null && $basketId !== $orderId) {
            throw new VerificationException('iyzico basketId does not match.', $raw);
        }

        if ($query->pending) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Pending,
                transactionId: QueryResponse::transactionId($query),
                orderId: $orderId,
                authCode: IyzicoJson::stringOrNull($raw['authCode'] ?? null),
                rrn: IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: [
                    'callback' => $callback->raw,
                    'retrieve' => $raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                    'token' => $callback->token,
                ],
                installment: max(1, (int) ($raw['installment'] ?? 1)),
            );
        }

        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Failed,
                transactionId: QueryResponse::transactionId($query),
                orderId: $orderId,
                authCode: IyzicoJson::stringOrNull($raw['authCode'] ?? null),
                rrn: IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: [
                    'callback' => $callback->raw,
                    'retrieve' => $raw,
                    'query' => $query->raw,
                    'amount' => $amount,
                    'token' => $callback->token,
                ],
                installment: max(1, (int) ($raw['installment'] ?? 1)),
            );
        }

        self::assertAmount($query, $amount);

        $installment = max(1, (int) ($raw['installment'] ?? 1));
        $surcharge = QueryResponse::surchargeAmount($query);

        return new PaymentResponse(
            success: true,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: QueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: IyzicoJson::stringOrNull($raw['authCode'] ?? null),
            rrn: IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: [
                'callback' => $callback->raw,
                'retrieve' => $raw,
                'query' => $query->raw,
                'amount' => $amount,
                'paidAmount' => QueryResponse::amount($query),
                'token' => $callback->token,
            ],
            installment: $installment,
            vftAmount: $installment > 1 ? QueryResponse::amount($query) : null,
            surchargeAmount: $surcharge,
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
                $query->resultDetail ?: 'iyzico query did not approve the payment.',
                $query->raw,
            );
        }

        self::assertAmount($query, $amount);

        $installment = max(1, (int) ($query->raw['installment'] ?? 1));
        $surcharge = QueryResponse::surchargeAmount($query);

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
                'paidAmount' => QueryResponse::amount($query),
            ],
            installment: $installment,
            vftAmount: $installment > 1 ? QueryResponse::amount($query) : null,
            surchargeAmount: $surcharge,
        );
    }

    private static function assertAmount(QueryResponseModel $query, int $amount): void
    {
        if (!QueryResponse::amountsMatch($query, $amount)) {
            throw new VerificationException('iyzico query amount does not match.', $query->raw);
        }
    }
}
