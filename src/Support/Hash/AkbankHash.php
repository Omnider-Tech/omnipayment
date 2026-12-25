<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class AkbankHash
{
    public function generate(string $value, string $secretKey): string
    {
        return base64_encode(hash_hmac('sha512', $value, $secretKey, true));
    }

    /**
     * @param list<string> $parts
     */
    public function generateFrom(array $parts, string $secretKey): string
    {
        return $this->generate(implode('', $parts), $secretKey);
    }

    public function verify(string $value, string $expected, string $secretKey): bool
    {
        return hash_equals($this->generate($value, $secretKey), $this->normalizeHash($expected));
    }

    public function normalizeHash(string $hash): string
    {
        $decoded = urldecode($hash);

        return str_replace(' ', '+', $decoded);
    }

    public function normalizeHashParams(string $hashParams): string
    {
        return str_replace(['%2B', '%2b'], '+', $hashParams);
    }
}
