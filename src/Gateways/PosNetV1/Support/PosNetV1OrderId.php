<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNetV1\Support;

use OmniPayment\Exceptions\PaymentException;

final class PosNetV1OrderId
{
    public static function payment(string $orderId): string
    {
        return self::pad($orderId, 20, '');
    }

    public static function followUp(string $orderId, bool $threeD): string
    {
        $trimmed = trim($orderId);
        if (strlen($trimmed) === 24) {
            return $trimmed;
        }

        return self::pad($trimmed, 24, $threeD ? 'TDS_' : '');
    }

    private static function pad(string $orderId, int $length, string $prefix): string
    {
        $normalized = preg_replace('/[^A-Za-z0-9]/', '', trim($orderId)) ?? '';
        if ($normalized === '') {
            throw new PaymentException('order.id is required for PosNet V1.');
        }

        $room = $length - strlen($prefix);
        if (strlen($normalized) > $room) {
            throw new PaymentException("PosNet V1 order.id must be at most {$room} alphanumeric characters.");
        }

        return $prefix . str_pad($normalized, $room, '0', STR_PAD_LEFT);
    }
}
