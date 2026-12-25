<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Requests;

use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Support\Currency;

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
        string $orderId,
        string $lang,
        array $body,
    ): array {
        return [
            'MbrId' => $mbrId,
            'MerchantId' => $merchantId,
            'UserCode' => $userCode,
            'UserPass' => $userPass,
            'OrgOrderId' => $orderId,
        ] + $body + ['Lang' => strtoupper($lang)];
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
            'Currency' => Currency::numeric($currency),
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
            'Currency' => Currency::numeric($currency),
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
            'Currency' => Currency::numeric($currency),
        ];
    }
}
