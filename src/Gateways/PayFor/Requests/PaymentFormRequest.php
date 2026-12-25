<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\PayFor\PayForCurrency;
use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Hash\PayForHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $mbrId,
        string $merchantId,
        string $userCode,
        string $merchantPass,
        string $lang,
        int $installment,
        string $txnType,
        PayForHash $hash,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('PayFor amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayFor payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $lang = strtoupper($lang);
        if (!in_array($lang, ['TR', 'EN'], true)) {
            throw new PaymentException('PayFor lang must be TR or EN.');
        }

        $data = [
            'MbrId' => $mbrId,
            'MerchantID' => $merchantId,
            'UserCode' => $userCode,
            'OrderId' => $orderId,
            'Lang' => $lang,
            'SecureType' => '3DHost',
            'TxnType' => $txnType,
            'PurchAmount' => PayForXml::amount($request->amount),
            'InstallmentCount' => $installment > 1 ? (string) $installment : '0',
            'Currency' => $currency->numeric(),
            'OkUrl' => $successUrl,
            'FailUrl' => $errorUrl,
            'Rnd' => bin2hex(random_bytes(10)),
        ];

        $data['Hash'] = $hash->generateForm($data, $merchantPass);

        return $data;
    }

    public static function requireCurrency(string $currency): PayForCurrency
    {
        $parsed = PayForCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("PayFor currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    public static function assertCurrency(string $currency): void
    {
        self::requireCurrency($currency);
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("PayFor {$field} must use HTTPS.");
        }
    }
}
