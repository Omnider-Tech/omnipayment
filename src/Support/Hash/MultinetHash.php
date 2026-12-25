<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class MultinetHash
{
    public function generate(string $value): string
    {
        return base64_encode(hash('sha256', $value, true));
    }

    /**
     * @param list<string> $parts
     */
    public function generateFrom(array $parts): string
    {
        return $this->generate(implode('', $parts));
    }

    public function verify(string $value, string $expected): bool
    {
        return hash_equals($this->generate($value), $expected);
    }

    public function normalizeResponseSign(string $sign): string
    {
        $decoded = urldecode($sign);

        return str_replace(' ', '+', $decoded);
    }
}
