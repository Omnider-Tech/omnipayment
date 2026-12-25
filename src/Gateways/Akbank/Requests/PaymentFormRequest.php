<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Akbank\AkbankCurrency;
use OmniPayment\Gateways\Akbank\Support\AkbankIds;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\AkbankHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $merchantSafeId,
        string $terminalSafeId,
        string $secretKey,
        string $lang,
        int $installment,
        ?string $subMerchantId,
        AkbankHash $hash,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('Akbank amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Akbank payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $lang = strtoupper($lang);
        if (!in_array($lang, ['TR', 'EN'], true)) {
            throw new PaymentException('Akbank lang must be TR or EN.');
        }

        $email = trim((string) ($request->customerEmail ?? ''));
        if ($email !== '') {
            $email = mb_substr($email, 0, 64);
        }

        $data = [
            'paymentModel' => '3D_PAY_HOSTING',
            'txnCode' => '3000',
            'merchantSafeId' => $merchantSafeId,
            'terminalSafeId' => $terminalSafeId,
            'orderId' => $orderId,
            'lang' => $lang,
            'amount' => Currency::toDecimal($request->amount),
            'currencyCode' => $currency->numeric(),
            'installCount' => (string) max(1, $installment),
            'okUrl' => $successUrl,
            'failUrl' => $errorUrl,
            'randomNumber' => AkbankIds::randomNumber(),
            'requestDateTime' => AkbankIds::requestDateTime(),
        ];

        if ($email !== '') {
            $data['emailAddress'] = $email;
        }

        if ($subMerchantId !== null && $subMerchantId !== '') {
            $data['subMerchantId'] = $subMerchantId;
        }

        $data['hash'] = $hash->generateFrom([
            $data['paymentModel'],
            $data['txnCode'],
            $data['merchantSafeId'],
            $data['terminalSafeId'],
            $data['orderId'],
            $data['lang'],
            $data['amount'],
            '',
            '',
            '',
            $data['currencyCode'],
            $data['installCount'],
            $data['okUrl'],
            $data['failUrl'],
            $data['emailAddress'] ?? '',
            $data['subMerchantId'] ?? '',
            '',
            '',
            '',
            $data['randomNumber'],
            $data['requestDateTime'],
            '',
        ], $secretKey);

        return $data;
    }

    public static function requireCurrency(string $currency): AkbankCurrency
    {
        $parsed = AkbankCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("Akbank currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Akbank {$field} must use HTTPS.");
        }
    }
}
