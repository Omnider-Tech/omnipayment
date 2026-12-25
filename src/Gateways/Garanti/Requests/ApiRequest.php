<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Garanti\GarantiCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Support\Hash\GarantiHash;

final class ApiRequest
{
    /**
     * @param array<string, mixed> $transaction
     * @param array<string, string>|null $card
     * @param array<string, mixed>|null $recurring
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
        string $cardNumber = '',
        ?array $card = null,
        ?array $recurring = null,
        string $version = '512',
        ?string $subMerchantId = null,
        string $subMerchantPath = 'Terminal.SubMerchantID',
    ): array {
        $amount = (string) ($transaction['Amount'] ?? '');
        $currency = (string) ($transaction['CurrencyCode'] ?? '');

        $payload = [
            'Mode' => $mode,
            'Version' => $version,
            'Terminal' => [
                'ProvUserID' => $provUser,
                'HashData' => $hash->generateApi($orderId, $terminalId, $amount, $currency, $password, $cardNumber),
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

        if ($card !== null) {
            $payload['Card'] = $card;
        }
        if ($recurring !== null) {
            $payload['Order']['Recurring'] = $recurring;
        }

        return self::withSubMerchant($payload, $subMerchantId, $subMerchantPath);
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
    public static function history(int $amount, string $currency): array
    {
        return [
            'Type' => 'orderhistoryinq',
            'ListPageNum' => '0',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function bin(string $bin, string $currency = 'TRY'): array
    {
        return [
            'Type' => 'bininq',
            'Amount' => '1',
            'CurrencyCode' => self::currencyCode($currency),
            'BINInq' => [
                'Group' => 'A',
                'CardType' => 'A',
                'BINNum' => $bin,
            ],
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

    /**
     * @return array<string, string>
     */
    public static function sale(string $txnType, int $amount, string $currency, int $installment): array
    {
        return [
            'Type' => $txnType,
            'InstallmentCnt' => $installment > 1 ? (string) $installment : '',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function provision(
        string $txnType,
        int $amount,
        string $currency,
        int $installment,
        string $cavv,
        string $eci,
        string $xid,
        string $md,
    ): array {
        return [
            'Type' => $txnType,
            'InstallmentCnt' => $installment > 1 ? (string) $installment : '',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'CardholderPresentCode' => '13',
            'MotoInd' => 'N',
            'Secure3D' => [
                'AuthenticationCode' => $cavv,
                'SecurityLevel' => $eci,
                'TxnID' => $xid,
                'Md' => $md,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function card(Card $card): array
    {
        $fields = PaymentFormRequest::cardFields($card);

        return [
            'Number' => $fields['cardnumber'],
            'ExpireDate' => PaymentFormRequest::expireDate($card),
            'CVV2' => $fields['cardcvv2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function recurring(string $frequencyType, int $frequency, int $paymentCount, string $startDate): array
    {
        return [
            'Type' => 'R',
            'TotalPaymentNum' => (string) max(1, $paymentCount),
            'FrequencyType' => $frequencyType,
            'FrequencyInterval' => (string) max(1, $frequency),
            'StartDate' => $startDate,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function recurringVoid(int $amount, string $currency): array
    {
        return [
            'Type' => 'recurringvoid',
            'Amount' => (string) $amount,
            'CurrencyCode' => self::currencyCode($currency),
            'CardholderPresentCode' => '0',
            'MotoInd' => 'N',
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function withSubMerchant(array $payload, ?string $subMerchantId, string $path): array
    {
        if ($subMerchantId === null || $subMerchantId === '') {
            return $payload;
        }

        $keys = explode('.', $path !== '' ? $path : 'Terminal.SubMerchantID');
        $field = (string) array_pop($keys);
        $target = &$payload;
        foreach ($keys as $key) {
            if (!isset($target[$key]) || !is_array($target[$key])) {
                $target[$key] = [];
            }
            $target = &$target[$key];
        }
        $target[$field] = $subMerchantId;

        return $payload;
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
