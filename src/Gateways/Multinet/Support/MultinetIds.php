<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Support;

final class MultinetIds
{
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return strtolower(vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)));
    }

    public static function padMerchantId(string $merchantId): string
    {
        return str_pad(trim($merchantId), 6, '0', STR_PAD_LEFT);
    }

    public static function looksLikeClientRef(string $value): bool
    {
        return str_contains($value, '-');
    }
}
