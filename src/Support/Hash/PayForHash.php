<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class PayForHash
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
            $fields['MbrId']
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

    public function generateCallback(
        string $merchantId,
        string $merchantPass,
        string $orderId,
        string $authCode,
        string $procReturnCode,
        string $threeDStatus,
        string $responseRnd,
        string $userCode,
    ): string {
        return $this->generate(
            $merchantId . $merchantPass . $orderId . $authCode . $procReturnCode . $threeDStatus . $responseRnd . $userCode,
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
        $decoded = urldecode($hash);

        return str_replace(' ', '+', $decoded);
    }
}
