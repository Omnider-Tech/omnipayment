<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class KuveytHash
{
    public function hashedPassword(string $password): string
    {
        return $this->sha1($password);
    }

    public function generateRequest(
        string $merchantId,
        string $orderId,
        string $amount,
        string $okUrl,
        string $failUrl,
        string $userName,
        string $password,
    ): string {
        return $this->sha1(
            $merchantId . $orderId . $amount . $okUrl . $failUrl . $userName . $this->hashedPassword($password),
        );
    }

    public function generateProvision(
        string $merchantId,
        string $orderId,
        string $amount,
        string $userName,
        string $password,
    ): string {
        return $this->sha1(
            $merchantId . $orderId . $amount . $userName . $this->hashedPassword($password),
        );
    }

    public function generateCallback(
        string $orderId,
        string $responseCode,
        string $remoteOrderId,
        string $password,
    ): string {
        return $this->sha1(
            $orderId . $responseCode . $remoteOrderId . $this->hashedPassword($password),
        );
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($expected, $this->normalize($given));
    }

    public function normalize(string $hash): string
    {
        return str_replace(' ', '+', urldecode($hash));
    }

    private function sha1(string $plain): string
    {
        return base64_encode(sha1($this->bytes($plain), true));
    }

    private function bytes(string $plain): string
    {
        $converted = @mb_convert_encoding($plain, 'ISO-8859-9', 'UTF-8');

        return is_string($converted) ? $converted : $plain;
    }
}
