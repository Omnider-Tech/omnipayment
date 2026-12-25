<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Requests;

use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Models\Card;

final class ApiRequest
{
    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public static function payload(
        string $mbrId,
        string $merchantId,
        string $userCode,
        string $userPass,
        string $lang,
        array $body,
        ?string $orgOrderId = null,
    ): array {
        $payload = [
            'MbrId' => $mbrId,
            'MerchantId' => $merchantId,
            'UserCode' => $userCode,
            'UserPass' => $userPass,
        ];
        if ($orgOrderId !== null && $orgOrderId !== '') {
            $payload['OrgOrderId'] = $orgOrderId;
        }

        return $payload + $body + ['Lang' => strtoupper($lang)];
    }

    /**
     * @return array<string, string>
     */
    public static function refund(int $amount, string $currency): array
    {
        return [
            'SecureType' => 'NonSecure',
            'TxnType' => 'Refund',
            'PurchAmount' => PayForXml::amount($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cancel(string $currency): array
    {
        return [
            'SecureType' => 'NonSecure',
            'TxnType' => 'Void',
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function query(): array
    {
        return [
            'SecureType' => 'Inquiry',
            'TxnType' => 'OrderInquiry',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function capture(int $amount, string $currency): array
    {
        return [
            'SecureType' => 'NonSecure',
            'TxnType' => 'PostAuth',
            'PurchAmount' => PayForXml::amount($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
        ];
    }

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
    ): array {
        return [
            'MOTO' => '0',
            'OrderId' => $orderId,
            'SecureType' => 'NonSecure',
            'TxnType' => $txnType,
            'PurchAmount' => PayForXml::amount($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'InstallmentCount' => $installment > 1 ? (string) $installment : '0',
        ] + PaymentFormRequest::cardFields($card);
    }

    /**
     * @return array<string, string>
     */
    public static function provision(string $requestGuid, string $orderId): array
    {
        return [
            'RequestGuid' => $requestGuid,
            'OrderId' => $orderId,
            'SecureType' => '3DModelPayment',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function history(string $orderId): array
    {
        return [
            'SecureType' => 'Report',
            'OrderId' => $orderId,
            'TxnType' => 'TxnHistory',
        ];
    }
}
