<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Garanti\GarantiCurrency;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Hash\GarantiHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $provUser,
        string $userId,
        string $password,
        string $storeKey,
        string $companyName,
        string $lang,
        string $clientIp,
        int $installment,
        string $txnType,
        bool $testMode,
        bool $secure3d,
        GarantiHash $hash,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('Garanti amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Garanti payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $lang = strtolower($lang);
        if (!in_array($lang, ['tr', 'en'], true)) {
            throw new PaymentException('Garanti lang must be TR or EN.');
        }

        $ip = trim((string) ($request->clientIp ?? ''));
        if ($ip === '') {
            $ip = $clientIp;
        }
        if ($ip === '') {
            $ip = '127.0.0.1';
        }

        $email = trim((string) ($request->customerEmail ?? ''));

        $data = [
            'mode' => $testMode ? 'TEST' : 'PROD',
            'apiversion' => '512',
            'secure3dsecuritylevel' => $secure3d ? '3D_OOS_PAY' : 'OOS_PAY',
            'terminalprovuserid' => $provUser,
            'terminaluserid' => $userId,
            'terminalmerchantid' => $merchantId,
            'terminalid' => $terminalId,
            'orderid' => $orderId,
            'successurl' => $successUrl,
            'errorurl' => $errorUrl,
            'customeremailaddress' => $email,
            'customeripaddress' => $ip,
            'companyname' => $companyName,
            'lang' => $lang,
            'txntimestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'refreshtime' => '1',
            'txntype' => $txnType,
            'txnamount' => (string) $request->amount,
            'txncurrencycode' => $currency->numeric(),
            'txninstallmentcount' => $installment > 1 ? (string) $installment : '',
        ];

        $data['secure3dhash'] = $hash->generateForm($data, $storeKey, $password);

        return $data;
    }

    public static function requireCurrency(string $currency): GarantiCurrency
    {
        $parsed = GarantiCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("Garanti currency [{$currency}] is not supported.");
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
            throw new PaymentException("Garanti {$field} must use HTTPS.");
        }
    }
}
