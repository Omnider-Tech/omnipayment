<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Support\Currency;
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
            'CurrencyCode' => Currency::numeric($currency),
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
            'CurrencyCode' => Currency::numeric($currency),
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
            'CurrencyCode' => Currency::numeric($currency),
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
            'CurrencyCode' => Currency::numeric($currency),
            'OriginalRetrefNum' => $retrefNum,
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }
}
