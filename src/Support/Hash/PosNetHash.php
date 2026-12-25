<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class PosNetHash
{
    public function generate(string $plain): string
    {
        return base64_encode(hash('sha256', $plain, true));
    }

    public function firstHash(string $encKey, string $terminalId): string
    {
        return $this->generate($encKey . ';' . $terminalId);
    }

    public function mac(
        string $xid,
        string $amount,
        string $currency,
        string $merchantId,
        string $encKey,
        string $terminalId,
    ): string {
        return $this->generate(
            $xid . ';' . $amount . ';' . $currency . ';' . $merchantId . ';' . $this->firstHash($encKey, $terminalId),
        );
    }

    public function responseMac(
        string $mdStatus,
        string $xid,
        string $amount,
        string $currency,
        string $merchantId,
        string $encKey,
        string $terminalId,
    ): string {
        return $this->generate(
            $mdStatus . ';' . $xid . ';' . $amount . ';' . $currency . ';' . $merchantId . ';' . $this->firstHash($encKey, $terminalId),
        );
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '' || $expected === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }
}
