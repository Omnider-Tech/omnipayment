<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\NestPay\NestPayCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\NestPayHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $clientId,
        string $storeKey,
        string $storeType,
        string $lang,
        int $installment,
        string $tranType,
        ?string $notifyUrl,
        NestPayHash $hash,
        ?Card $card = null,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('NestPay amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for NestPay payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $lang = strtolower($lang);
        if (!in_array($lang, ['tr', 'en'], true)) {
            throw new PaymentException('NestPay lang must be tr or en.');
        }

        $data = [
            'clientid' => $clientId,
            'storetype' => $storeType,
            'hashAlgorithm' => 'ver3',
            'TranType' => $tranType,
            'amount' => Currency::toDecimal($request->amount),
            'currency' => $currency->numeric(),
            'oid' => $orderId,
            'okUrl' => $successUrl,
            'failUrl' => $errorUrl,
            'Instalment' => $installment > 1 ? (string) $installment : '',
            'lang' => $lang,
            'rnd' => bin2hex(random_bytes(10)),
        ];

        $email = trim((string) ($request->customerEmail ?? ''));
        if ($email !== '') {
            $data['email'] = mb_substr($email, 0, 64);
        }

        if ($notifyUrl !== null && $notifyUrl !== '') {
            self::assertHttpsUrl($notifyUrl, 'notifyUrl');
            $data['callbackUrl'] = $notifyUrl;
        }

        if ($card !== null) {
            $data['pan'] = preg_replace('/\D+/', '', $card->number) ?? $card->number;
            $data['Ecom_Payment_Card_ExpDate_Month'] = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
            $data['Ecom_Payment_Card_ExpDate_Year'] = self::year2($card->expireYear);
            $data['cv2'] = (string) ($card->cvv ?? '');
        }

        $data['hash'] = $hash->generate($data, $storeKey);
        $data['encoding'] = 'utf-8';

        return $data;
    }

    public static function requireCurrency(string $currency): NestPayCurrency
    {
        $parsed = NestPayCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("NestPay currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    public static function assertCurrency(string $currency): void
    {
        self::requireCurrency($currency);
    }

    private static function year2(string $year): string
    {
        $digits = preg_replace('/\D+/', '', $year) ?? '';

        return strlen($digits) === 4 ? substr($digits, -2) : str_pad($digits, 2, '0', STR_PAD_LEFT);
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("NestPay {$field} must use HTTPS.");
        }
    }
}
