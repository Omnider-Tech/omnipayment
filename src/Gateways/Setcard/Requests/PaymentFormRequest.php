<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\SetcardHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $storeKey,
        SetcardHash $hash,
    ): array {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Setcard payments support TRY only.');
        }

        if ($request->amount <= 0) {
            throw new PaymentException('Setcard amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Setcard payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $amount = Currency::toDecimal($request->amount);
        $fields = [
            'merchantid' => $merchantId,
            'terminalid' => $terminalId,
            'hash' => $hash->generateFrom([$merchantId, $terminalId, $orderId, $amount, $successUrl, $errorUrl, $storeKey]),
            'orderid' => $orderId,
            'amount' => $amount,
            'successurl' => $successUrl,
            'errorurl' => $errorUrl,
        ];

        $clientIp = trim((string) $request->clientIp);
        if ($clientIp !== '') {
            $fields['customeripaddress'] = $clientIp;
        }

        $email = trim((string) $request->customerEmail);
        if ($email !== '') {
            $fields['customeremail'] = $email;
        }

        return $fields;
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Setcard {$field} must use HTTPS.");
        }
    }
}
