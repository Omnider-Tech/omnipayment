<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Garanti\GarantiCurrency;
use OmniPayment\Models\Card;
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
        ?string $secureLevel = null,
        ?Card $card = null,
        ?string $subMerchantId = null,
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
        $level = $secureLevel ?? ($secure3d ? '3D_OOS_PAY' : 'OOS_PAY');
        if (!in_array($level, ['3D_OOS_PAY', 'OOS_PAY', '3D', '3D_PAY'], true)) {
            throw new PaymentException('Garanti secure3dsecuritylevel must be 3D_OOS_PAY, OOS_PAY, 3D or 3D_PAY.');
        }

        $data = [
            'mode' => $testMode ? 'TEST' : 'PROD',
            'apiversion' => '512',
            'secure3dsecuritylevel' => $level,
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

        if (in_array($level, ['3D', '3D_PAY'], true)) {
            if ($card === null) {
                throw new PaymentException('Garanti 3D form requires a card.');
            }
            $data += self::cardFields($card);
        }

        $data['secure3dhash'] = $hash->generateForm($data, $storeKey, $password);

        if ($subMerchantId !== null && $subMerchantId !== '') {
            $data['submerchantid'] = $subMerchantId;
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public static function cardFields(Card $card): array
    {
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        if ($pan === '') {
            throw new PaymentException('Garanti card number is required.');
        }

        $cvv = trim((string) ($card->cvv ?? ''));
        if ($cvv === '') {
            throw new PaymentException('Garanti card CVV is required.');
        }

        $month = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
        $year = preg_replace('/\D+/', '', $card->expireYear) ?? '';
        $year2 = strlen($year) === 4 ? substr($year, -2) : str_pad($year, 2, '0', STR_PAD_LEFT);

        return [
            'cardnumber' => $pan,
            'cardexpiredatemonth' => $month,
            'cardexpiredateyear' => $year2,
            'cardcvv2' => $cvv,
        ];
    }

    public static function expireDate(Card $card): string
    {
        $fields = self::cardFields($card);

        return $fields['cardexpiredatemonth'] . $fields['cardexpiredateyear'];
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
