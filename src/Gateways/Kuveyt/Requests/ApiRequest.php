<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Requests;

use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Support\Hash\KuveytHash;

final class ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function provision(
        string $merchantId,
        string $customerId,
        string $userName,
        string $password,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $md,
        KuveytHash $hash,
    ): array {
        $amountText = (string) $amount;

        return [
            'APIVersion' => 'TDV2.0.0',
            'HashData' => $hash->generateProvision($merchantId, $orderId, $amountText, $userName, $password),
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'TransactionType' => 'Sale',
            'InstallmentCount' => KuveytXml::installment($installment),
            'Amount' => $amountText,
            'DisplayAmount' => $amountText,
            'CurrencyCode' => KuveytXml::currency($currency),
            'MerchantOrderId' => $orderId,
            'TransactionSecurity' => '3',
            'KuveytTurkVPosAdditionalData' => [
                'AdditionalData' => [
                    'Key' => 'MD',
                    'Data' => $md,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function nonSecure(
        string $merchantId,
        string $customerId,
        string $userName,
        string $password,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $cardNumber,
        string $expireYear,
        string $expireMonth,
        string $cvv,
        string $holderName,
        KuveytHash $hash,
    ): array {
        $amountText = (string) $amount;
        $data = [
            'APIVersion' => 'TDV2.0.0',
            'HashData' => '',
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'TransactionType' => 'Sale',
            'TransactionSecurity' => '1',
            'MerchantOrderId' => $orderId,
            'Amount' => $amountText,
            'DisplayAmount' => $amountText,
            'CurrencyCode' => KuveytXml::currency($currency),
            'InstallmentCount' => KuveytXml::installment($installment),
            'CardHolderName' => $holderName,
            'CardNumber' => $cardNumber,
            'CardExpireDateYear' => $expireYear,
            'CardExpireDateMonth' => $expireMonth,
            'CardCVV2' => $cvv,
        ];
        $data['HashData'] = $hash->generateProvision($merchantId, $orderId, $amountText, $userName, $password);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function soap(
        string $operation,
        string $merchantId,
        string $customerId,
        string $userName,
        string $password,
        string $orderId,
        string $currency,
        int $amount,
        ?string $remoteOrderId,
        ?string $rrn,
        ?string $stan,
        ?string $authCode,
        KuveytHash $hash,
    ): array {
        $amountText = (string) $amount;
        $vpos = [
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'APIVersion' => 'TDV2.0.0',
            'InstallmentMaturityCommisionFlag' => '0',
            'HashData' => $hash->generateProvision($merchantId, $orderId, $amountText, $userName, $password),
            'SubMerchantId' => '0',
            'CardType' => 'Visa',
            'BatchID' => '0',
            'TransactionType' => $operation,
            'InstallmentCount' => '0',
            'Amount' => $amountText,
            'DisplayAmount' => $amountText,
            'CancelAmount' => $amountText,
            'MerchantOrderId' => $orderId,
            'CurrencyCode' => KuveytXml::currency($currency),
            'FECAmount' => '0',
            'QeryId' => '0',
            'DebtId' => '0',
            'SurchargeAmount' => '0',
            'SGKDebtAmount' => '0',
            'TransactionSecurity' => '1',
        ];

        $request = [
            'IsFromExternalNetwork' => true,
            'BusinessKey' => '0',
            'ResourceId' => '0',
            'ActionId' => '0',
            'LanguageId' => '0',
            'CustomerId' => $customerId,
            'MailOrTelephoneOrder' => true,
            'Amount' => $amountText,
            'MerchantId' => $merchantId,
            'MerchantOrderId' => $orderId,
            'OrderId' => $remoteOrderId ?? '0',
            'VPosMessage' => $vpos,
        ];

        if ($operation === 'GetMerchantOrderDetail') {
            $request['StartDate'] = (new \DateTimeImmutable('-360 day'))->format('Y-m-d\TH:i:s');
            $request['EndDate'] = (new \DateTimeImmutable())->format('Y-m-d\TH:i:s');
            $request['TransactionType'] = '0';
            $request['Amount'] = '0';
            $request['VPosMessage']['Amount'] = '0';
            $request['VPosMessage']['DisplayAmount'] = '0';
            $request['VPosMessage']['CancelAmount'] = '0';
            $request['VPosMessage']['HashData'] = $hash->generateProvision($merchantId, $orderId, '0', $userName, $password);
        }

        if ($rrn !== null) {
            $request['RRN'] = $rrn;
        }
        if ($stan !== null) {
            $request['Stan'] = $stan;
        }
        if ($authCode !== null) {
            $request['ProvisionNumber'] = $authCode;
        }

        return $request;
    }
}
