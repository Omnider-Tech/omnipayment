<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class ParamHash
{
    public function request(string $plain): string
    {
        $encoded = mb_convert_encoding($plain, 'ISO-8859-9');

        return base64_encode(hash('sha1', $encoded, true));
    }

    public function tryPayment(
        string $clientCode,
        string $guid,
        string $installment,
        string $amount,
        string $total,
        string $orderId,
    ): string {
        return $this->request($clientCode . $guid . $installment . $amount . $total . $orderId);
    }

    public function foreignOrPreAuth(
        string $clientCode,
        string $guid,
        string $amount,
        string $total,
        string $orderId,
        string $failUrl,
        string $successUrl,
    ): string {
        return $this->request($clientCode . $guid . $amount . $total . $orderId . $failUrl . $successUrl);
    }

    public function threeD(
        string $islemGuid,
        string $md,
        string $mdStatus,
        string $orderId,
        string $guid,
    ): string {
        return base64_encode(hash('sha1', $islemGuid . $md . $mdStatus . $orderId . $guid, true));
    }

    public function callback(
        string $clientCode,
        string $guid,
        string $dekontId,
        string $amount,
        string $orderId,
        string $islemId,
    ): string {
        return base64_encode(hash('sha1', $clientCode . $guid . $dekontId . $amount . $orderId . $islemId, true));
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }
}
