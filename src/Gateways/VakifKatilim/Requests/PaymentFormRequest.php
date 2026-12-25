<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Hash\VakifKatilimHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $merchantId,
        string $customerId,
        string $userName,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        if ($request->amount <= 0) {
            throw new PaymentException('Vakıf Katılım amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Vakıf Katılım payment form.');
        }

        self::assertHttpsUrl($request->successUrl, 'successUrl');
        self::assertHttpsUrl($request->errorUrl, 'errorUrl');

        return [
            'UserName' => $userName,
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'MerchantOrderId' => $orderId,
            'Amount' => (string) $request->amount,
            'FECCurrencyCode' => VakifKatilimXml::currency($request->currency),
            'OkUrl' => $request->successUrl,
            'FailUrl' => $request->errorUrl,
            'PaymentType' => '1',
        ];
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Vakıf Katılım {$field} must use HTTPS.");
        }
    }
}
