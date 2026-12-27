<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Models\Request\PaymentRequest as PaymentRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\SetcardHash;

final class PaymentRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function createQr(
        PaymentRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $storeKey,
        int $channel,
        SetcardHash $hash,
    ): array {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Setcard payments support TRY only.');
        }

        if ($request->amount <= 0) {
            throw new PaymentException('Setcard amount must be greater than 0.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Setcard CreateQRCode.');
        }

        $amount = Currency::toDecimal($request->amount);

        return [
            'Merchantid' => $merchantId,
            'Terminalid' => $terminalId,
            'Orderid' => $orderId,
            'Amount' => $amount,
            'Channel' => $channel,
            'Hash' => $hash->generateFrom([$merchantId, $terminalId, $orderId, $amount, $storeKey]),
        ];
    }
}
