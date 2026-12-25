<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class ParatikaHash
{
    public function callback(
        string $merchantPaymentId,
        string $customerId,
        string $sessionToken,
        string $responseCode,
        string $random,
        string $secretKey,
    ): string {
        return hash('sha512', $merchantPaymentId . '|' . $customerId . '|' . $sessionToken . '|' . $responseCode . '|' . $random . '|' . $secretKey);
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '' || $expected === '') {
            return false;
        }

        return hash_equals(strtolower($expected), strtolower($given));
    }
}
