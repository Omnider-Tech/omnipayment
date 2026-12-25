<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class PosNetV1Hash
{
    public function generate(string $plain): string
    {
        return base64_encode(hash('sha256', $plain, true));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function fromParams(array $data, string $macParams, string $encKey): string
    {
        $plain = '';
        foreach (explode(':', $macParams) as $name) {
            if ($name === '') {
                continue;
            }
            $plain .= $this->find($data, $name);
        }

        return $this->generate($plain . $encKey);
    }

    public function formMac(
        string $merchantNo,
        string $terminalNo,
        string $amount,
        string $encKey,
        ?string $cardNo = null,
        ?string $cvv = null,
        ?string $expireDate = null,
    ): string {
        $plain = $merchantNo . $terminalNo;
        if ($cardNo !== null) {
            $plain .= $cardNo . (string) $cvv . (string) $expireDate;
        }

        return $this->generate($plain . $amount . $encKey);
    }

    public function threeDMac(
        string $merchantNo,
        string $terminalNo,
        string $secureTransactionId,
        string $cavv,
        string $eci,
        string $mdStatus,
        string $encKey,
    ): string {
        return $this->generate(
            $merchantNo . $terminalNo . $secureTransactionId . $cavv . $eci . $mdStatus . $encKey,
        );
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '' || $expected === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function find(array $data, string $name): string
    {
        if (array_key_exists($name, $data) && (is_scalar($data[$name]) || $data[$name] === null)) {
            return (string) $data[$name];
        }

        foreach ($data as $value) {
            if (!is_array($value)) {
                continue;
            }
            $found = $this->find($value, $name);
            if ($found !== '' || array_key_exists($name, $value)) {
                return $found;
            }
        }

        return '';
    }
}
