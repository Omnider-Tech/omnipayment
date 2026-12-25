<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class NestPayHash
{
    /**
     * @param array<string, mixed> $fields
     */
    public function generate(array $fields, string $storeKey): string
    {
        $keys = array_keys($fields);
        natcasesort($keys);

        $plain = '';
        foreach ($keys as $key) {
            if (in_array(strtolower((string) $key), ['hash', 'encoding', 'nationalidno'], true) || is_array($fields[$key])) {
                continue;
            }

            $plain .= $this->escape((string) $fields[$key]) . '|';
        }

        return base64_encode(hash('sha512', $plain . $this->escape($storeKey), true));
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function verify(array $fields, string $given, string $storeKey): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($this->generate($fields, $storeKey), $this->normalize($given));
    }

    public function normalize(string $hash): string
    {
        $decoded = urldecode($hash);

        return str_replace(' ', '+', $decoded);
    }

    private function escape(string $value): string
    {
        return str_replace('|', '\\|', str_replace('\\', '\\\\', $value));
    }
}
