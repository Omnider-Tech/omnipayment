<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Responses;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Response\PaymentFormResponse as PaymentFormResponseModel;
use OmniPayment\Support\Hash\IyzicoHash;
use OmniPayment\Support\ThreeDFormBuilder;

final class PaymentFormResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(
        array $raw,
        string $orderId,
        int $amount,
        string $secretKey,
        IyzicoHash $hash,
        ThreeDFormBuilder $formBuilder,
    ): PaymentFormResponseModel {
        if (!IyzicoJson::isApiSuccess($raw)) {
            throw new PaymentException(
                IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico checkout form could not be initialized.',
                $raw,
            );
        }

        $token = IyzicoJson::stringOrNull($raw['token'] ?? null);
        $conversationId = IyzicoJson::stringOrNull($raw['conversationId'] ?? null) ?? $orderId;
        if ($token === null) {
            throw new PaymentException('iyzico checkout form token is missing.', $raw);
        }

        $signature = IyzicoJson::stringOrNull($raw['signature'] ?? null);
        if ($signature !== null) {
            $expected = $hash->responseSignature([$conversationId, $token], $secretKey);
            if (!$hash->verify($expected, $signature)) {
                throw new PaymentException('iyzico checkout form signature is invalid.', $raw);
            }
        }

        $pageUrl = IyzicoJson::stringOrNull($raw['paymentPageUrl'] ?? null) ?? '';
        if ($pageUrl !== '' && parse_url($pageUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('iyzico paymentPageUrl must use HTTPS.', $raw);
        }

        $html = IyzicoJson::htmlContent($raw['checkoutFormContent'] ?? '');
        if ($html === '' && $pageUrl !== '') {
            $html = $formBuilder->build($pageUrl, [], 'iyzico');
        }
        if ($html === '') {
            throw new PaymentException('iyzico checkout form content is missing.', $raw);
        }

        $fields = [
            'token' => $token,
            'conversationId' => $conversationId,
        ];
        if ($pageUrl !== '') {
            $fields['paymentPageUrl'] = $pageUrl;
        }

        return new PaymentFormResponseModel(
            action: $pageUrl,
            html: $html,
            fields: $fields,
            orderId: $orderId,
            amount: $amount,
        );
    }
}
