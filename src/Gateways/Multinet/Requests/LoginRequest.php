<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Gateways\Multinet\Support\MultinetIds;

final class LoginRequest
{
    /**
     * @return array<string, string>
     */
    public static function payload(string $appToken, string $email, string $password): array
    {
        return [
            'appToken' => $appToken,
            'languageCode' => 'tr-TR',
            'requestId' => MultinetIds::uuid(),
            'email' => $email,
            'password' => $password,
        ];
    }
}
