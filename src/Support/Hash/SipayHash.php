<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class SipayHash
{
    /**
     * @param list<string> $parts
     */
    public function generate(array $parts, string $appSecret): string
    {
        return hash_hmac('sha256', implode('|', $parts), $appSecret);
    }

    /**
     * @param list<string|null> $parts
     */
    public function verify(array $parts, string $received, string $appSecret): bool
    {
        if (preg_match('/^[0-9a-f]{64}$/i', $received) !== 1) {
            return false;
        }
        $normalized = [];
        foreach ($parts as $part) {
            $normalized[] = $part ?? '';
        }

        return hash_equals($this->generate($normalized, $appSecret), strtolower($received));
    }
}
