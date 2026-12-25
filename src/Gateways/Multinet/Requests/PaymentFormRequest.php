<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetIds;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Hash\MultinetHash;

final class PaymentFormRequest
{
    /**
     * @return array<string, string>
     */
    public static function fields(
        PaymentFormRequestModel $request,
        string $merchantId,
        string $terminalId,
        string $saltKey,
        string $authorizationToken,
        string $merchantProductId,
        MultinetHash $hash,
    ): array {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Multinet payments support TRY only.');
        }

        if ($request->amount <= 0) {
            throw new PaymentException('Multinet amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Multinet payment form.');
        }

        $successUrl = trim($request->successUrl);
        $errorUrl = trim($request->errorUrl);
        self::assertHttpsUrl($successUrl, 'successUrl');
        self::assertHttpsUrl($errorUrl, 'errorUrl');

        $requestId = MultinetIds::uuid();
        $amount = MultinetAmount::format($request->amount);
        $sign = $hash->generateFrom([
            $saltKey,
            $merchantId,
            $terminalId,
            $orderId,
            $amount,
            $merchantProductId,
            $requestId,
        ]);

        return [
            'authorizationToken' => $authorizationToken,
            'requestId' => $requestId,
            'sign' => $sign,
            'responseSuccessUrl' => $successUrl,
            'responseErrorUrl' => $errorUrl,
            'merchantId' => $merchantId,
            'terminalId' => $terminalId,
            'transferClientRequestRefNo' => $orderId,
            'transactionDetails[0][MerchantProductId]' => $merchantProductId,
            'transactionDetails[0][Amount]' => $amount,
        ];
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Multinet {$field} must use HTTPS.");
        }
    }
}
