<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Support;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Models\Request\PaymentRequest;

final class TokenFlexMedia
{
    /**
     * @return array{type: int, data: string}
     */
    public static function resolve(PaymentRequest $request): array
    {
        $data = trim((string) ($request->paymentCode ?? ''));
        if ($data === '') {
            throw new PaymentException('TokenFlex paymentCode is required.');
        }

        $type = $request->salesMediaType;
        if ($type === null) {
            $type = preg_match('/^\d{4,8}$/', $data) === 1 ? 3 : 2;
        }

        if ($type < 1 || $type > 6) {
            throw new PaymentException('TokenFlex salesMediaType must be between 1 and 6.');
        }

        if ($type === 6 && ($request->applicationId === null || $request->applicationId < 1)) {
            throw new PaymentException('TokenFlex SalesMediaType 6 requires applicationId.');
        }

        return ['type' => $type, 'data' => $data];
    }
}
