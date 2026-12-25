<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Support;

final class AkbankIds
{
    public static function randomNumber(): string
    {
        return strtoupper(bin2hex(random_bytes(64)));
    }

    public static function requestDateTime(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Istanbul')))->format('Y-m-d\TH:i:s') . '.000';
    }
}
