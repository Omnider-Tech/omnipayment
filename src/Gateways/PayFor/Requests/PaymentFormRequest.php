<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\PayFor\PayForCurrency;
use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Models\Card;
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
        string $secureType = '3DHost',
        ?Card $card = null,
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

        if (!in_array($secureType, ['3DHost', '3DModel', '3DPay'], true)) {
            throw new PaymentException('PayFor SecureType must be 3DHost, 3DModel or 3DPay.');
        }

        $data = [
            'MbrId' => $mbrId,
            'MerchantID' => $merchantId,
            'UserCode' => $userCode,
            'OrderId' => $orderId,
            'Lang' => $lang,
            'SecureType' => $secureType,
            'TxnType' => $txnType,
            'PurchAmount' => PayForXml::amount($request->amount),
            'InstallmentCount' => $installment > 1 ? (string) $installment : '0',
            'Currency' => $currency->numeric(),
            'OkUrl' => $successUrl,
            'FailUrl' => $errorUrl,
            'Rnd' => bin2hex(random_bytes(10)),
        ];

        if ($secureType !== '3DHost') {
            if ($card === null) {
                throw new PaymentException('PayFor 3D form requires a card.');
            }
            $data += self::cardFields($card);
        }

        $data['Hash'] = $hash->generateForm($data, $merchantPass);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public static function cardFields(Card $card): array
    {
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        if ($pan === '') {
            throw new PaymentException('PayFor card number is required.');
        }

        $cvv = trim((string) ($card->cvv ?? ''));
        if ($cvv === '') {
            throw new PaymentException('PayFor card CVV is required.');
        }

        return [
            'CardHolderName' => trim((string) ($card->holderName ?? '')),
            'Pan' => $pan,
            'Expiry' => self::expiryMmYy($card),
            'Cvv2' => $cvv,
        ];
    }

    public static function expiryMmYy(Card $card): string
    {
        $month = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
        $year = preg_replace('/\D+/', '', $card->expireYear) ?? '';
        $year2 = strlen($year) === 4 ? substr($year, -2) : str_pad($year, 2, '0', STR_PAD_LEFT);

        return $month . $year2;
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
