<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class GarantiHash
{
    public function securityData(string $password, string $terminalId): string
    {
        return $this->sha1($password . $this->paddedTerminalId($terminalId));
    }

    /**
     * @param array<string, string> $fields
     */
    public function generateForm(array $fields, string $storeKey, string $password): string
    {
        return $this->sha512(
            $fields['terminalid']
            . $fields['orderid']
            . $fields['txnamount']
            . $fields['txncurrencycode']
            . $fields['successurl']
            . $fields['errorurl']
            . $fields['txntype']
            . $fields['txninstallmentcount']
            . $storeKey
            . $this->securityData($password, $fields['terminalid']),
        );
    }

    public function generateApi(
        string $orderId,
        string $terminalId,
        string $amount,
        string $currencyCode,
        string $password,
        string $cardNumber = '',
    ): string {
        return $this->sha512(
            $orderId
            . $terminalId
            . $cardNumber
            . $amount
            . $currencyCode
            . $this->securityData($password, $terminalId),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function generateCallback(array $payload, string $hashParams, string $storeKey): string
    {
        $plain = '';
        foreach (explode(':', $hashParams) as $name) {
            if ($name === '') {
                continue;
            }
            $plain .= $this->payloadValue($payload, $name);
        }

        return $this->sha512($plain . $storeKey);
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($expected, strtoupper($this->normalize($given)));
    }

    public function normalize(string $hash): string
    {
        return str_replace(' ', '+', urldecode($hash));
    }

    public function paddedTerminalId(string $terminalId): string
    {
        return str_pad($terminalId, 9, '0', STR_PAD_LEFT);
    }

    private function sha1(string $plain): string
    {
        return strtoupper(hash('sha1', $this->bytes($plain)));
    }

    private function sha512(string $plain): string
    {
        return strtoupper(hash('sha512', $this->bytes($plain)));
    }

    private function bytes(string $plain): string
    {
        $converted = @mb_convert_encoding($plain, 'ISO-8859-9', 'UTF-8');

        return is_string($converted) ? $converted : $plain;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadValue(array $payload, string $key): string
    {
        if (array_key_exists($key, $payload) && !is_array($payload[$key])) {
            return (string) $payload[$key];
        }

        $wanted = strtolower($key);
        foreach ($payload as $name => $value) {
            if (strtolower((string) $name) === $wanted && !is_array($value)) {
                return (string) $value;
            }
        }

        return '';
    }
}
