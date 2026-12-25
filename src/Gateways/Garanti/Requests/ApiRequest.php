<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Garanti\GarantiCurrency;
use OmniPayment\Support\Hash\GarantiHash;

final class ApiRequest
{
    /**
     * @param array<string, mixed> $transaction
     * @return array<string, mixed>
     */
    public static function payload(
        string $mode,
        string $provUser,
        string $userId,
        string $terminalId,
        string $merchantId,
        string $orderId,
        string $clientIp,
        string $email,
        array $transaction,
        string $password,
        GarantiHash $hash,
    ): array {
        $amount = (string) ($transaction['Amount'] ?? '');
        $currency = (string) ($transaction['CurrencyCode'] ?? '');

        return [
            'Mode' => $mode,
            'Version' => '512',
            'Terminal' => [
                'ProvUserID' => $provUser,
                'HashData' => $hash->generateApi($orderId, $terminalId, $amount, $currency, $password),
                'UserID' => $userId,
                'ID' => $terminalId,
                'MerchantID' => $merchantId,
            ],
            'Customer' => [
                'IPAddress' => $clientIp,
                'EmailAddress' => $email,
            ],
            'Order' => [
                'OrderID' => $orderId,
                'GroupID' => '',
            ],
            'Transaction' => $transaction,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function query(int $amount, string $currency): array
    {
        return [
            'Type' => 'orderinq',
            'ListPageNum' => '0',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cancel(int $amount, string $currency, string $retrefNum): array
    {
        return [
            'Type' => 'void',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'OriginalRetrefNum' => $retrefNum,
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function refund(int $amount, string $currency, string $retrefNum): array
    {
        return [
            'Type' => 'refund',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'OriginalRetrefNum' => $retrefNum,
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function capture(int $amount, string $currency, string $retrefNum): array
    {
        return [
            'Type' => 'postauth',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'OriginalRetrefNum' => $retrefNum,
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    private static function currencyCode(string $currency): string
    {
        $parsed = GarantiCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Garanti currency [{$currency}] is not supported.");
        }

        return $parsed->numeric();
    }
}
