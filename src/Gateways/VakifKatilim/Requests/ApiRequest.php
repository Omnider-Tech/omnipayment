<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Support\Currency;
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
        string $paymentType = '1',
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId,
            'PaymentType' => $paymentType,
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
        string $currency = 'TRY',
        string $paymentType = '1',
    ): array {
        $amountText = (string) $amount;
        $currencyCode = VakifKatilimXml::currency($currency);
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'OkUrl' => $okUrl,
            'FailUrl' => $failUrl,
            'HashData' => $hash->generateRequest($merchantId, $orderId, $amountText, $okUrl, $failUrl, $userName, $password),
            'HashPassword' => $hash->hashedPassword($password),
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
            'DisplayAmount' => Currency::toDecimal($amount),
            'FECAmount' => '0',
            'CurrencyCode' => $currencyCode,
            'FECCurrencyCode' => $currencyCode,
            'MerchantOrderId' => $orderId,
            'PaymentType' => $paymentType,
            'TransactionSecurity' => '3',
        ];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function preAuth(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $cardNumber,
        string $expireMonth,
        string $expireYear,
        string $cvv,
        string $holderName,
        string $clientIp,
        string $password,
        VakifKatilimHash $hash,
        ?string $cardGuid = null,
        string $paymentType = '1',
    ): array {
        $amountText = (string) $amount;
        $currencyCode = VakifKatilimXml::currency($currency);
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'CustomerIPAddress' => $clientIp,
            'MerchantOrderId' => $orderId,
            'InstallmentCount' => VakifKatilimXml::installment($installment),
            'Amount' => $amountText,
            'DisplayAmount' => Currency::toDecimal($amount),
            'FECAmount' => '0',
            'CurrencyCode' => $currencyCode,
            'FECCurrencyCode' => $currencyCode,
            'APIVersion' => '1.0.0',
            'PaymentType' => $paymentType,
            'TransactionSecurity' => '5',
        ];
        if ($cardGuid !== null && $cardGuid !== '') {
            $data['CardGuid'] = $cardGuid;
        } else {
            $data['CardNumber'] = $cardNumber;
            $data['CardExpireDateMonth'] = $expireMonth;
            $data['CardExpireDateYear'] = $expireYear;
            $data['CardCVV2'] = $cvv;
            $data['CardHolderName'] = $holderName;
        }
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, $amountText, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function mailOrder(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $clientIp,
        string $password,
        VakifKatilimHash $hash,
        ?string $cardGuid = null,
        ?string $cardNumber = null,
        ?string $expireMonth = null,
        ?string $expireYear = null,
        ?string $cvv = null,
        ?string $holderName = null,
        ?string $identityTaxNumber = null,
        string $paymentType = '1',
    ): array {
        $amountText = (string) $amount;
        $currencyCode = VakifKatilimXml::currency($currency);
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'CustomerIPAddress' => $clientIp,
            'MerchantOrderId' => $orderId,
            'InstallmentCount' => VakifKatilimXml::installment($installment),
            'Amount' => $amountText,
            'DisplayAmount' => Currency::toDecimal($amount),
            'FECAmount' => '0',
            'CurrencyCode' => $currencyCode,
            'FECCurrencyCode' => $currencyCode,
            'APIVersion' => '1.0.0',
            'PaymentType' => $paymentType,
            'TransactionSecurity' => '1',
        ];
        if ($cardGuid !== null && $cardGuid !== '') {
            $data['CardGuid'] = $cardGuid;
        }
        if ($cardNumber !== null && $cardNumber !== '') {
            $data['CardNumber'] = $cardNumber;
            $data['CardHolderName'] = (string) ($holderName ?? 'Card Holder');
            if ($identityTaxNumber !== null && $identityTaxNumber !== '') {
                $data['IdentityTaxNumber'] = $identityTaxNumber;
            } else {
                $data['CardExpireDateMonth'] = (string) $expireMonth;
                $data['CardExpireDateYear'] = (string) $expireYear;
                $data['CardCVV2'] = (string) $cvv;
            }
        }
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, $amountText, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function nonSecure(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $cardNumber,
        string $expireMonth,
        string $expireYear,
        string $cvv,
        string $holderName,
        string $clientIp,
        string $password,
        VakifKatilimHash $hash,
        string $paymentType = '1',
    ): array {
        $amountText = (string) $amount;
        $currencyCode = VakifKatilimXml::currency($currency);
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'CustomerIPAddress' => $clientIp,
            'MerchantOrderId' => $orderId,
            'InstallmentCount' => VakifKatilimXml::installment($installment),
            'Amount' => $amountText,
            'DisplayAmount' => Currency::toDecimal($amount),
            'FECAmount' => '0',
            'CurrencyCode' => $currencyCode,
            'FECCurrencyCode' => $currencyCode,
            'APIVersion' => '1.0.0',
            'CardNumber' => $cardNumber,
            'CardExpireDateMonth' => $expireMonth,
            'CardExpireDateYear' => $expireYear,
            'CardCVV2' => $cvv,
            'CardHolderName' => $holderName,
            'PaymentType' => $paymentType,
            'TransactionSecurity' => '5',
        ];
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, $amountText, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function selectOrder(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $startDate,
        string $endDate,
        string $password,
        VakifKatilimHash $hash,
        ?int $amount = null,
        ?string $authCode = null,
        ?string $orderId = null,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'StartDate' => $startDate,
            'EndDate' => $endDate,
            'LowerLimit' => $amount !== null ? Currency::toDecimal($amount) : '0',
            'UpperLimit' => $amount !== null ? Currency::toDecimal($amount) : '0',
            'ProvNumber' => (string) ($authCode ?? ''),
            'OrderStatus' => '',
            'TranResult' => '',
            'OrderNo' => (string) ($orderId ?? ''),
        ];
        $data['HashData'] = $hash->generateApi($merchantId, '', '', $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function preAuthFollowUp(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $orderId,
        string $remoteOrderId,
        string $clientIp,
        string $password,
        VakifKatilimHash $hash,
        ?int $amount = null,
    ): array {
        $data = self::account($merchantId, $customerId, $userName, $subMerchantId) + [
            'HashPassword' => $hash->hashedPassword($password),
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId,
            'CustomerIPAddress' => $clientIp,
        ];
        if ($amount !== null) {
            $data['Amount'] = (string) $amount;
            $data['DisplayAmount'] = Currency::toDecimal($amount);
        }
        $data['HashData'] = $hash->generateApi($merchantId, $orderId, $amount !== null ? (string) $amount : '', $userName, $password);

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
