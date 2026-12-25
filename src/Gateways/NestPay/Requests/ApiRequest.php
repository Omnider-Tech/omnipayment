<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Requests;

use OmniPayment\Support\Currency;

final class ApiRequest
{
    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public static function payload(
        string $username,
        string $password,
        string $clientId,
        array $body,
    ): array {
        return [
            'Name' => $username,
            'Password' => $password,
            'ClientId' => $clientId,
        ] + $body;
    }

    /**
     * @return array<string, mixed>
     */
    public static function refund(string $orderId, int $amount, string $currency): array
    {
        return [
            'Type' => 'Credit',
            'OrderId' => $orderId,
            'Total' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cancel(string $orderId): array
    {
        return [
            'Type' => 'Void',
            'OrderId' => $orderId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function query(string $orderId): array
    {
        return [
            'OrderId' => $orderId,
            'Extra' => ['ORDERSTATUS' => 'QUERY'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function capture(string $orderId, ?int $amount, string $currency): array
    {
        $data = [
            'Type' => 'PostAuth',
            'OrderId' => $orderId,
        ];

        if ($amount !== null) {
            $data['Total'] = Currency::toDecimal($amount);
            $data['Currency'] = PaymentFormRequest::requireCurrency($currency)->numeric();
        }

        return $data;
    }

    /**
     * @param array<string, mixed>|null $pbOrder
     * @return array<string, mixed>
     */
    public static function sale(
        string $type,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $number,
        string $expires,
        string $cvv,
        string $clientIp,
        string $mode,
        ?array $pbOrder = null,
    ): array {
        $data = [
            'Type' => $type,
            'IPAddress' => $clientIp,
            'OrderId' => $orderId,
            'Total' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'Instalment' => $installment > 1 ? (string) $installment : '',
            'Number' => $number,
            'Expires' => $expires,
            'Cvv2Val' => $cvv,
            'Mode' => $mode,
        ];
        if ($pbOrder !== null) {
            $data['PbOrder'] = $pbOrder;
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public static function provision(
        string $type,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $md,
        string $xid,
        string $eci,
        string $cavv,
        string $clientIp,
        string $mode,
    ): array {
        return [
            'Type' => $type,
            'IPAddress' => $clientIp,
            'OrderId' => $orderId,
            'Total' => Currency::toDecimal($amount),
            'Currency' => PaymentFormRequest::requireCurrency($currency)->numeric(),
            'Instalment' => $installment > 1 ? (string) $installment : '',
            'Number' => $md,
            'PayerTxnId' => $xid,
            'PayerSecurityLevel' => $eci,
            'PayerAuthenticationCode' => $cavv,
            'Mode' => $mode,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function history(string $orderId): array
    {
        return [
            'OrderId' => $orderId,
            'Extra' => ['ORDERHISTORY' => 'QUERY'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function recurringQuery(string $recurringId): array
    {
        return [
            'Extra' => [
                'ORDERSTATUS' => 'QUERY',
                'RECURRINGID' => $recurringId,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function recurringCancel(string $recurringId): array
    {
        return [
            'Type' => 'Void',
            'Extra' => ['RECURRINGID' => $recurringId],
        ];
    }
}
