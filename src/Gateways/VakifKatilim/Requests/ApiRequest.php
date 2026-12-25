<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Support\Hash\VakifKatilimHash;

final class ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function account(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
    ): array {
        return [
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'SubMerchantId' => $subMerchantId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function query(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'MerchantOrderId' => $orderId,
        ];
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, '', $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function cancel(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        string $remoteOrderId,
        int $amount,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId,
            'PaymentType' => '1',
            'Amount' => (string) $amount,
        ];
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, (string) $amount, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function refund(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        string $remoteOrderId,
        int $amount,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId,
            'Amount' => (string) $amount,
        ];
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, (string) $amount, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function provision(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        int $amount,
        int $installment,
        string $okUrl,
        string $failUrl,
        string $md,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $amountText = (string) $amount;
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'OkUrl' => $okUrl,
            'FailUrl' => $failUrl,
            'HashData' => $hash->generateRequest($merchantId, $orderId, $amountText, $okUrl, $failUrl, $userName, $password),
            'APIVersion' => '1.0.0',
            'AdditionalData' => [
                'AdditionalDataList' => [
                    'VPosAdditionalData' => [
                        'Key' => 'MD',
                        'Data' => $md,
                    ],
                ],
            ],
            'InstallmentCount' => VakifKatilimXml::installment($installment),
            'Amount' => $amountText,
            'MerchantOrderId' => $orderId,
            'TransactionSecurity' => '3',
        ];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function capture(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        string $remoteOrderId,
        string $clientIp,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId,
            'CustomerIPAddress' => $clientIp,
        ];
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, '', $userName, $password);

        return $data;
    }
}
