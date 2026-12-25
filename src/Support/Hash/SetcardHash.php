<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class SetcardHash
{
    public function generate(string $value): string
    {
        $bytes = mb_convert_encoding($value, 'ISO-8859-9', 'UTF-8');
        if (!is_string($bytes)) {
            $bytes = $value;
        }

        return base64_encode(hash('sha256', $bytes, true));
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
}
