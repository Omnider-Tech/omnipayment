<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class InterPosHash
{
    public function generate(string $plain): string
    {
        return base64_encode(sha1($plain, true));
    }

    /**
     * @param array<string, string> $fields
     */
    public function generateForm(array $fields, string $merchantPass): string
    {
        return $this->generate(
            $fields['ShopCode']
            . $fields['OrderId']
            . $fields['PurchAmount']
            . $fields['OkUrl']
            . $fields['FailUrl']
            . $fields['TxnType']
            . $fields['InstallmentCount']
            . $fields['Rnd']
            . $merchantPass,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function generateCallback(array $payload, string $merchantPass): string
    {
        $hashParams = trim((string) ($payload['HASHPARAMS'] ?? $payload['HashParams'] ?? ''));
        if ($hashParams === '') {
            return '';
        }

        $plain = '';
        foreach (explode(':', $hashParams) as $name) {
            if ($name === '') {
                continue;
            }
            $plain .= (string) ($payload[$name] ?? '');
        }

        return $this->generate($plain . $merchantPass);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function hashParamsIncludeOrderId(array $payload): bool
    {
        $hashParams = trim((string) ($payload['HASHPARAMS'] ?? $payload['HashParams'] ?? ''));
        if ($hashParams === '') {
            return false;
        }

        foreach (explode(':', $hashParams) as $name) {
            if (strcasecmp($name, 'OrderId') === 0) {
                return true;
            }
        }

        return false;
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '' || $expected === '') {
            return false;
        }

        return hash_equals($expected, $this->normalize($given));
    }

    public function normalize(string $hash): string
    {
        $decoded = urldecode($hash);

        return str_replace(' ', '+', $decoded);
    }
}
