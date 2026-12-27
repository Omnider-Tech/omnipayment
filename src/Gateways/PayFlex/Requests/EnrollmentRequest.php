<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Installment;

final class EnrollmentRequest
{
    /**
     * @return array<string, string>
     */
    public static function toForm(
        ThreeDFormRequest $request,
        string $merchantId,
        string $password,
        string $verifyId,
        ?int $merchantType = null,
        ?string $subMerchantId = null,
    ): array
    {
        if ($request->amount <= 0) {
            throw new \OmniPayment\Exceptions\PaymentException('PayFlex amount must be greater than 0.');
        }

        self::assertCallbackUrl($request->successUrl, 'successUrl');
        self::assertCallbackUrl($request->failureUrl, 'failureUrl');
        try {
            Installment::assert($request->installment, 'enrollment');
        } catch (\OmniPayment\Exceptions\GatewayException $e) {
            throw new VerificationException($e->getMessage());
        }

        $fields = [
            'MerchantId' => $merchantId,
            'MerchantPassword' => $password,
            'VerifyEnrollmentRequestId' => $verifyId,
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'ExpiryDate' => $request->card->expiryYyMm(),
            'PurchaseAmount' => Currency::toDecimal($request->amount),
            'Currency' => PayFlexCurrency::numericCode($request->currency),
            'BrandName' => $request->card->brandCode(),
            'SuccessUrl' => $request->successUrl,
            'FailureUrl' => $request->failureUrl,
        ];

        if ($request->card->holderName !== null && $request->card->holderName !== '') {
            $fields['CardHoldersName'] = $request->card->holderName;
        }

        if ($request->clientIp !== null && $request->clientIp !== '') {
            $fields['ClientIp'] = $request->clientIp;
        }

        if ($request->installment > 1) {
            $fields['InstallmentCount'] = (string) $request->installment;
        }

        if ($request->order?->id !== null && $request->order->id !== '') {
            $fields['SessionInfo'] = mb_substr($request->order->id, 0, 500);
        }

        if ($request->isRecurring) {
            if ($request->recurringFrequency === null || $request->recurringFrequency < 1) {
                throw new VerificationException('PayFlex recurring enrollment requires RecurringFrequency.');
            }
            if ($request->recurringEndDate === null || preg_match('/^\d{8}$/', $request->recurringEndDate) !== 1) {
                throw new VerificationException('PayFlex recurring enrollment requires RecurringEndDate as YYYYMMDD.');
            }
            $frequencyType = trim((string) $request->recurringFrequencyType);
            if (!in_array($frequencyType, ['Day', 'Month', 'Year'], true)) {
                throw new VerificationException('PayFlex recurring enrollment requires RecurringFrequencyType as Day, Month or Year.');
            }
            $fields['IsRecurring'] = 'true';
            $fields['RecurringFrequency'] = (string) $request->recurringFrequency;
            $fields['RecurringFrequencyType'] = $frequencyType;
            $fields['RecurringEndDate'] = $request->recurringEndDate;
            if ($request->recurringInstallmentCount !== null) {
                if ($request->recurringInstallmentCount < 1) {
                    throw new VerificationException('PayFlex recurring enrollment RecurringInstallmentCount must be at least 1.');
                }
                $fields['RecurringInstallmentCount'] = (string) $request->recurringInstallmentCount;
            }
            if ($request->recurringTriggerDate !== null && $request->recurringTriggerDate !== '') {
                if (preg_match('/^\d{8}$/', $request->recurringTriggerDate) !== 1) {
                    throw new VerificationException('PayFlex recurring enrollment TriggerDate must be YYYYMMDD.');
                }
                $fields['TriggerDate'] = $request->recurringTriggerDate;
            }
        }

        if ($merchantType === 1 || $merchantType === 2) {
            $fields['MerchantType'] = (string) $merchantType;
            if ($merchantType === 2) {
                $subMerchantId = trim((string) $subMerchantId);
                if ($subMerchantId === '') {
                    throw new VerificationException('PayFlex MerchantType 2 requires SubMerchantId.');
                }
                $fields['SubMerchantId'] = $subMerchantId;
            }
        }

        return $fields;
    }

    private static function assertCallbackUrl(string $url, string $field): void
    {
        if ($url === '' || strlen($url) > 255) {
            throw new VerificationException("PayFlex {$field} must be a URL of at most 255 characters.");
        }

        if (stripos($url, 'cvv') !== false) {
            throw new VerificationException("PayFlex {$field} must not contain cvv.");
        }

        if (preg_match('#^https?://#i', $url) !== 1) {
            throw new VerificationException("PayFlex {$field} must be an http or https URL.");
        }
    }
}
