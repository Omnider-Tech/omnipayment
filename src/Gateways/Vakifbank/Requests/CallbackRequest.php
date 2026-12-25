<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Support\Installment;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly array $payload,
        public readonly array $raw,
        public readonly string $merchantId,
        public readonly string $verifyEnrollmentRequestId,
        public readonly string $purchAmount,
        public readonly int $amountMinor,
        public readonly string $purchCurrency,
        public readonly string $status,
        public readonly string $mdStatus,
        public readonly string $eci,
        public readonly string $cavv,
        public readonly string $hash,
        public readonly ?int $installment = null,
    ) {
    }

    public static function fromVerifyRequest(VerifyRequest $request): self
    {
        $payload = self::sanitize($request->payload);

        $verifyId = self::field($payload, ['VerifyEnrollmentRequestId', 'MpiTransactionId']);
        $purchAmount = self::field($payload, ['PurchAmount', 'PurchaseAmount']);
        $purchCurrency = self::field($payload, ['PurchCurrency', 'Currency', 'CurrencyCode']);
        $status = self::field($payload, ['Status', 'ParesStatus']);
        $mdStatus = self::field($payload, ['MdStatus', 'mdStatus', 'MDStatus']);
        $eci = self::field($payload, ['Eci', 'ECI']);
        $cavv = self::field($payload, ['Cavv', 'CAVV']);
        $hash = self::field($payload, ['Hash', 'hash']);
        $merchantId = self::field($payload, ['MerchantId']);
        $installmentRaw = self::field($payload, ['InstallmentCount', 'NumberOfInstallments']);

        foreach ([
            'VerifyEnrollmentRequestId' => $verifyId,
            'PurchAmount' => $purchAmount,
            'PurchCurrency' => $purchCurrency,
            'Status' => $status,
            'MdStatus' => $mdStatus,
            'Hash' => $hash,
            'MerchantId' => $merchantId,
        ] as $name => $value) {
            if ($value === '') {
                throw new VerificationException("Vakıfbank 3D callback is missing [{$name}].", $payload);
            }
        }

        return new self(
            payload: $payload,
            raw: $payload,
            merchantId: $merchantId,
            verifyEnrollmentRequestId: $verifyId,
            purchAmount: $purchAmount,
            amountMinor: self::purchAmountToMinor($purchAmount),
            purchCurrency: $purchCurrency,
            status: $status,
            mdStatus: $mdStatus,
            eci: $eci === '' ? '' : str_pad($eci, 2, '0', STR_PAD_LEFT),
            cavv: $cavv,
            hash: $hash,
            installment: $installmentRaw === '' ? null : Installment::fromBank($installmentRaw),
        );
    }

    public function matchesEnrollment(VerifyRequest $request): void
    {
        if (!hash_equals($request->verifyEnrollmentRequestId, $this->verifyEnrollmentRequestId)) {
            throw new VerificationException('Vakıfbank 3D callback VerifyEnrollmentRequestId does not match enrollment.', $this->raw);
        }

        if ($request->amount !== $this->amountMinor) {
            throw new VerificationException('Vakıfbank 3D callback amount does not match enrollment.', $this->raw);
        }

        try {
            $requestCurrency = VakifbankCurrency::numericCode($request->currency);
            $callbackCurrency = VakifbankCurrency::numericCode($this->purchCurrency);
        } catch (\Throwable) {
            throw new VerificationException('Vakıfbank 3D callback currency does not match enrollment.', $this->raw);
        }

        if ($requestCurrency !== $callbackCurrency) {
            throw new VerificationException('Vakıfbank 3D callback currency does not match enrollment.', $this->raw);
        }

        if ($request->installment !== null) {
            if ($request->installment < 1) {
                throw new VerificationException('Vakıfbank 3D verify installment must be at least 1.', $this->raw);
            }

            $callbackInstallment = $this->installment ?? 1;
            if ($request->installment !== $callbackInstallment) {
                throw new VerificationException('Vakıfbank 3D callback installment does not match enrollment.', $this->raw);
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function sanitize(array $payload): array
    {
        foreach (['Pan', 'PAN', 'pan', 'Cvv', 'CVV', 'Cvv2', 'CVV2', 'MerchantPassword', 'Password'] as $secret) {
            unset($payload[$secret]);
        }

        return $payload;
    }

    public static function purchAmountToMinor(string $purchAmount): int
    {
        $value = trim($purchAmount);
        if ($value === '') {
            throw new VerificationException('Vakıfbank 3D callback amount is empty.');
        }

        if (str_contains($value, '.')) {
            return (int) round(((float) $value) * 100);
        }

        if (preg_match('/^\d+$/', $value) !== 1) {
            throw new VerificationException('Vakıfbank 3D callback amount is invalid.');
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $keys
     */
    private static function field(array $payload, array $keys): string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $payload) || is_array($payload[$key])) {
                continue;
            }

            $value = trim((string) $payload[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}
