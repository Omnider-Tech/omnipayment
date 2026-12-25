<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Denizbank\DenizbankCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\InterPosHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $shopCode,
        string $merchantPass,
        string $lang,
        int $installment,
        string $txnType,
        InterPosHash $hash,
        string $secureType = '3DHost',
        ?Card $card = null,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('DenizBank amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for DenizBank payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $lang = strtolower($lang);
        if (!in_array($lang, ['tr', 'en'], true)) {
            throw new PaymentException('DenizBank lang must be tr or en.');
        }

        if (!in_array($secureType, ['3DHost', '3DModel', '3DPay'], true)) {
            throw new PaymentException('DenizBank SecureType must be 3DHost, 3DModel or 3DPay.');
        }

        $data = [
            'ShopCode' => $shopCode,
            'OrderId' => $orderId,
            'Lang' => $lang,
            'SecureType' => $secureType,
            'TxnType' => $txnType,
            'PurchAmount' => Currency::toDecimal($request->amount),
            'InstallmentCount' => self::installment($installment),
            'Currency' => $currency->numeric(),
            'OkUrl' => $successUrl,
            'FailUrl' => $errorUrl,
            'Rnd' => bin2hex(random_bytes(10)),
        ];

        if ($secureType !== '3DHost') {
            if ($card === null) {
                throw new PaymentException('DenizBank 3D form requires a card.');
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
            throw new PaymentException('DenizBank card number is required.');
        }

        $cvv = trim((string) ($card->cvv ?? ''));
        if ($cvv === '') {
            throw new PaymentException('DenizBank card CVV is required.');
        }

        return [
            'CardType' => self::cardType($pan),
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

    public static function installment(int $installment): string
    {
        return $installment > 1 ? (string) $installment : '';
    }

    public static function cardType(string $pan): string
    {
        if (str_starts_with($pan, '4')) {
            return '0';
        }

        if (preg_match('/^5[1-5]/', $pan) === 1 || preg_match('/^2(2[2-9]|[3-6]|7[01])/', $pan) === 1) {
            return '1';
        }

        if (str_starts_with($pan, '34') || str_starts_with($pan, '37')) {
            return '2';
        }

        if (str_starts_with($pan, '9792') || str_starts_with($pan, '65')) {
            return '3';
        }

        return '0';
    }

    public static function requireCurrency(string $currency): DenizbankCurrency
    {
        $parsed = DenizbankCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("DenizBank currency [{$currency}] is not supported.");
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
            throw new PaymentException("DenizBank {$field} must use HTTPS.");
        }
    }
}
