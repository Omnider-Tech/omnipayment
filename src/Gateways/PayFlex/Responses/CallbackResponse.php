<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Responses;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayFlex\Requests\CallbackRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Support\Hash\PayFlexHash;

final class CallbackResponse
{
    public static function verify(
        VerifyRequest $request,
        CallbackRequest $callback,
        PayFlexHash $hash,
        string $merchantId,
    ): VerifyResponse {
        if (!hash_equals($merchantId, $callback->merchantId)) {
            throw new VerificationException('PayFlex 3D callback MerchantId does not match.', $callback->raw);
        }

        $callback->matchesEnrollment($request);

        if (!$hash->verify($callback->payload, $callback->hash)) {
            throw new VerificationException('PayFlex 3D hash verification failed.', $callback->raw);
        }

        $fullSecure = $callback->status === 'Y'
            && $callback->mdStatus === '1'
            && in_array($callback->eci, ['02', '05'], true)
            && $callback->cavv !== '';

        if (!$fullSecure) {
            throw new VerificationException('PayFlex 3D verification failed.', $callback->raw);
        }

        return new VerifyResponse(
            success: true,
            status: $callback->status,
            mdStatus: $callback->mdStatus,
            eci: $callback->eci,
            cavv: $callback->cavv,
            mpiTransactionId: $callback->verifyEnrollmentRequestId,
            raw: $callback->raw,
            amount: $callback->amountMinor,
            currency: PayFlexCurrency::alpha($callback->purchCurrency),
            installment: $callback->installment ?? 1,
        );
    }
}
