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
}
