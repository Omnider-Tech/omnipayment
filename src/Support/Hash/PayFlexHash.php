<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

use OmniPayment\Support\Currency;

final class PayFlexHash implements HashGeneratorInterface
{
    public function __construct(
        private readonly string $merchantId,
        private readonly string $merchantPassword,
    ) {
    }

    public function generate(array $payload): string
    {
        $eci = str_pad((string) ($payload['Eci'] ?? $payload['ECI'] ?? ''), 2, '0', STR_PAD_LEFT);
        $amount = (string) ($payload['PurchAmount'] ?? $payload['PurchaseAmount'] ?? '');
        $amount = str_contains($amount, '.') ? Currency::toMinorHashAmount($amount) : $amount;

        $value = implode('', [
            (string) ($payload['VerifyEnrollmentRequestId'] ?? ''),
            $this->merchantId,
            (string) ($payload['PurchCurrency'] ?? $payload['Currency'] ?? ''),
            $amount,
            $eci,
            (string) ($payload['Cavv'] ?? $payload['CAVV'] ?? ''),
            (string) ($payload['MdStatus'] ?? ''),
            (string) ($payload['Status'] ?? ''),
            $this->merchantPassword,
        ]);

        $bytes = mb_convert_encoding($value, 'ISO-8859-9', 'UTF-8');
        if (!is_string($bytes)) {
            $bytes = $value;
        }

        return base64_encode(hash('sha256', $bytes, true));
    }

    public function verify(array $payload, string $expected): bool
    {
        return hash_equals($this->generate($payload), $expected);
    }
}
