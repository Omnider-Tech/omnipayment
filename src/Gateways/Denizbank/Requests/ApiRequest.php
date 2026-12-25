<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Requests;

use OmniPayment\Models\Card;
use OmniPayment\Support\Currency;

final class ApiRequest
{
    /**
     * @return array<string, string>
     */
    public static function sale(
        string $txnType,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        Card $card,
        string $lang,
    ): array {
        return [
            'TxnType' => $txnType,
            'SecureType' => 'NonSecure',
            'OrderId' => $orderId,
            'PurchAmount' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'InstallmentCount' => PaymentFormRequest::installment($installment),
            'MOTO' => '0',
            'Lang' => $lang,
        ] + PaymentFormRequest::cardFields($card);
    }

    /**
     * @param array<string, mixed> $callback
     * @return array<string, string>
     */
    public static function provision(
        string $txnType,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        array $callback,
        string $lang,
    ): array {
        return [
            'TxnType' => $txnType,
            'SecureType' => 'NonSecure',
            'OrderId' => $orderId,
            'PurchAmount' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'InstallmentCount' => PaymentFormRequest::installment($installment),
            'MD' => (string) ($callback['MD'] ?? ''),
            'PayerTxnId' => (string) ($callback['PayerTxnId'] ?? ''),
            'Eci' => (string) ($callback['Eci'] ?? ''),
            'PayerAuthenticationCode' => (string) ($callback['PayerAuthenticationCode'] ?? ''),
            'MOTO' => '0',
            'Lang' => $lang,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function query(string $orderId, string $lang): array
    {
        return [
            'OrderId' => '',
            'orgOrderId' => $orderId,
            'TxnType' => 'StatusHistory',
            'SecureType' => 'NonSecure',
            'Lang' => $lang,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cancel(string $orderId, string $lang): array
    {
        return [
            'OrderId' => '',
            'orgOrderId' => $orderId,
            'TxnType' => 'Void',
            'SecureType' => 'NonSecure',
            'Lang' => $lang,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function refund(string $orderId, int $amount, string $lang): array
    {
        return [
            'OrderId' => '',
            'orgOrderId' => $orderId,
            'PurchAmount' => Currency::toDecimal($amount),
            'TxnType' => 'Refund',
            'SecureType' => 'NonSecure',
            'Lang' => $lang,
            'MOTO' => '0',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function capture(string $orderId, int $amount, string $currency, string $lang): array
    {
        return [
            'OrderId' => '',
            'orgOrderId' => $orderId,
            'PurchAmount' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'TxnType' => 'PostAuth',
            'SecureType' => 'NonSecure',
            'Lang' => $lang,
            'MOTO' => '0',
        ];
    }

    /**
     * @param array<string, string> $body
     * @return array<string, string>
     */
    public static function payload(
        string $shopCode,
        string $userCode,
        string $userPass,
        array $body,
    ): array {
        return [
            'ShopCode' => $shopCode,
            'UserCode' => $userCode,
            'UserPass' => $userPass,
        ] + $body;
    }
}
