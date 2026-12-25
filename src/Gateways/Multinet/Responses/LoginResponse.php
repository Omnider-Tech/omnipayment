<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Responses;

use DateTimeImmutable;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;

final class LoginResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $userToken,
        public readonly ?string $refreshToken,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly ?DateTimeImmutable $refreshExpiresAt,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromRaw(array $raw): self
    {
        if (!MultinetJson::succeeded($raw)) {
            throw new GatewayException(
                MultinetJson::resultMessage($raw) ?: 'Multinet login failed.',
                $raw,
            );
        }

        $result = MultinetJson::result($raw);
        $userToken = MultinetJson::stringOrNull(MultinetJson::get($result, 'UserToken')) ?? '';
        if ($userToken === '') {
            throw new GatewayException('Multinet login did not return a UserToken.', $raw);
        }

        return new self(
            userToken: $userToken,
            refreshToken: MultinetJson::stringOrNull(MultinetJson::get($result, 'RefreshToken')),
            expiresAt: self::parseDate(MultinetJson::stringOrNull(MultinetJson::get($result, 'ExpirationDate'))),
            refreshExpiresAt: self::parseDate(MultinetJson::stringOrNull(MultinetJson::get($result, 'RefreshTokenExpirationDate'))),
            raw: $raw,
        );
    }

    public static function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        foreach (['Y-m-d H:i:s.u', 'Y-m-d H:i:s', 'YmdHis'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);
            if ($parsed instanceof DateTimeImmutable) {
                return $parsed;
            }
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return (new DateTimeImmutable())->modify('+3 years');
        }
    }
}
