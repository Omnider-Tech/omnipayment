<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Metropol\Support;

use OmniPayment\Exceptions\GatewayException;

final class MetropolCrypto
{
    public static function encryptAccessData(string $json, string $saltKey): string
    {
        if (!function_exists('openssl_encrypt')) {
            throw new GatewayException('Metropol token encryption requires ext-openssl.');
        }

        $length = strlen($saltKey);
        $cipher = match (true) {
            $length >= 32 => 'aes-256-cbc',
            $length >= 24 => 'aes-192-cbc',
            default => 'aes-128-cbc',
        };

        $raw = openssl_encrypt($json, $cipher, $saltKey, OPENSSL_RAW_DATA, str_repeat("\0", 16));
        if ($raw === false) {
            throw new GatewayException('Metropol AES encryption failed.');
        }

        return base64_encode($raw);
    }
}
