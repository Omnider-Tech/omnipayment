<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Request\ThreeDFormRequest as ThreeDFormRequestModel;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\VakifKatilimHash;

final class ThreeDFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function payload(
        ThreeDFormRequestModel $request,
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $password,
        VakifKatilimHash $hash,
        string $paymentType = '1',
    ): array {
        if ($request->amount <= 0) {
            throw new PaymentException('Vakıf Katılım amount must be greater than 0.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Vakıf Katılım 3D form.');
        }

        self::assertHttpsUrl($request->successUrl, 'successUrl');
        self::assertHttpsUrl($request->failureUrl, 'failureUrl');

        $card = $request->card;
        $amount = (string) $request->amount;
        $currency = VakifKatilimXml::currency($request->currency);

        $data = [
            'OkUrl' => $request->successUrl,
            'FailUrl' => $request->failureUrl,
            'MerchantId' => $merchantId,
            'SubMerchantId' => $subMerchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => '0',
            'InstallmentCount' => VakifKatilimXml::installment($request->installment),
            'Amount' => $amount,
            'DisplayAmount' => Currency::toDecimal($request->amount),
            'FECAmount' => '0',
            'CurrencyCode' => $currency,
            'FECCurrencyCode' => $currency,
            'APIVersion' => '1.0.0',
            'CardNumber' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'CardExpireDateMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'CardExpireDateYear' => substr($card->expiryYyMm(), 0, 2),
            'CardCVV2' => (string) ($card->cvv ?? ''),
            'CardHolderName' => (string) ($card->holderName ?? 'Card Holder'),
            'PaymentType' => $paymentType,
            'SurchargeAmount' => '0',
            'SGKDebtAmount' => '0',
            'InstallmentMaturityCommisionFlag' => '0',
            'TransactionSecurity' => '3',
            'DebtId' => '0',
        ];
        $data['HashData'] = $hash->generateRequest(
            $merchantId,
            $orderId,
            $amount,
            $request->successUrl,
            $request->failureUrl,
            $userName,
            $password,
        );

        return $data;
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Vakıf Katılım {$field} must use HTTPS.");
        }
    }
}
