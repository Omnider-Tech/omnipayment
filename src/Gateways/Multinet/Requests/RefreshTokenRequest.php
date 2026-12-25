<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Gateways\Multinet\Support\MultinetIds;

final class RefreshTokenRequest
{
    /**
     * @return array<string, string>
     */
    public static function payload(string $appToken, string $refreshToken): array
    {
        return [
            'appToken' => $appToken,
            'languageCode' => 'tr-TR',
            'requestId' => MultinetIds::uuid(),
            'refreshToken' => $refreshToken,
        ];
    }
}
