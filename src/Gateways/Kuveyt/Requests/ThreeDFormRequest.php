<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Models\Request\ThreeDFormRequest as ThreeDFormRequestModel;
use OmniPayment\Support\Hash\KuveytHash;

final class ThreeDFormRequest
{
    /**
     * @param array<string, string> $billing
     * @return array<string, mixed>
     */
    public static function payload(
        ThreeDFormRequestModel $request,
        string $merchantId,
        string $customerId,
        string $userName,
        string $password,
        string $clientIp,
        array $billing,
        KuveytHash $hash,
    ): array {
        if ($request->amount <= 0) {
            throw new PaymentException('Kuveyt amount must be greater than 0.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Kuveyt 3D form.');
        }

        self::assertHttpsUrl($request->successUrl, 'successUrl');
        self::assertHttpsUrl($request->failureUrl, 'failureUrl');

        $card = $request->card;
        $amount = (string) $request->amount;
        $ip = trim((string) ($request->clientIp ?? $clientIp)) ?: '127.0.0.1';

        $data = [
            'APIVersion' => 'TDV2.0.0',
            'OkUrl' => $request->successUrl,
            'FailUrl' => $request->failureUrl,
            'HashData' => '',
            'MerchantId' => $merchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'CardNumber' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'CardExpireDateYear' => substr($card->expiryYyMm(), 0, 2),
            'CardExpireDateMonth' => substr($card->expiryYyMm(), 2, 2),
            'CardCVV2' => (string) ($card->cvv ?? ''),
            'CardHolderName' => (string) ($card->holderName ?? 'Card Holder'),
            'CardType' => self::cardType($card->number),
            'TransactionType' => 'Sale',
            'InstallmentCount' => KuveytXml::installment($request->installment),
            'Amount' => $amount,
            'DisplayAmount' => $amount,
            'CurrencyCode' => KuveytXml::currency($request->currency),
            'MerchantOrderId' => $orderId,
            'TransactionSecurity' => '3',
            'DeviceData' => [
                'DeviceChannel' => '02',
                'ClientIP' => $ip,
            ],
            'CardHolderData' => [
                'BillAddrCity' => $billing['city'],
                'BillAddrCountry' => $billing['country'],
                'BillAddrLine1' => $billing['address'],
                'BillAddrPostCode' => $billing['postcode'],
                'BillAddrState' => $billing['state'],
                'Email' => $billing['email'],
                'MobilePhone' => [
                    'Cc' => $billing['phone_cc'],
                    'Subscriber' => $billing['phone'],
                ],
            ],
        ];

        $data['HashData'] = $hash->generateRequest(
            $merchantId,
            $orderId,
            $amount,
            $request->successUrl,
            $request->failureUrl,
            $userName,
            $password,
        );

        return $data;
    }

    public static function cardType(string $number): string
    {
        $pan = preg_replace('/\D+/', '', $number) ?? '';
        if (str_starts_with($pan, '9792')) {
            return 'Troy';
        }
        if (str_starts_with($pan, '4')) {
            return 'Visa';
        }

        return 'MasterCard';
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Kuveyt {$field} must use HTTPS.");
        }
    }
}
