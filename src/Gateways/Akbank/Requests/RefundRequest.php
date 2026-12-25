<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Akbank\AkbankCurrency;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\RefundRequest as RefundRequestModel;
use OmniPayment\Support\Currency;

final class RefundRequest
{
    public static function orderId(?string $orderId, string $referenceTransactionId): string
    {
        $resolved = trim((string) ($orderId ?? ''));
        if ($resolved !== '') {
            return $resolved;
        }

        $reference = trim($referenceTransactionId);
        if ($reference === '') {
            throw new RefundException('orderId is required for Akbank refund.');
        }

        return $reference;
    }

    public static function assertPositiveAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new RefundException('Akbank refund amount must be greater than 0.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(
        string $merchantSafeId,
        string $terminalSafeId,
        string $orderId,
        int $amount,
        string $currency,
        ?string $subMerchantId = null,
    ): array {
        $parsed = AkbankCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new RefundException("Akbank currency [{$currency}] is not supported.");
        }

        self::assertPositiveAmount($amount);

        return ApiRequest::payload(
            $merchantSafeId,
            $terminalSafeId,
            '1002',
            $orderId,
            $subMerchantId,
            [
                'amount' => Currency::toDecimal($amount),
                'currencyCode' => $parsed->numericInt(),
            ],
        );
    }

    public static function fromRefund(RefundRequestModel $request): string
    {
        return self::orderId($request->orderId, $request->referenceTransactionId);
    }

    public static function fromPartial(PartialRefundRequest $request): string
    {
        return self::orderId($request->orderId, $request->referenceTransactionId);
    }
}
