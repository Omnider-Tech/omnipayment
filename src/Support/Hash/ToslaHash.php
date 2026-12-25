<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class ToslaHash
{
    public function request(string $apiPass, string $clientId, string $apiUser, string $rnd, string $timeSpan): string
    {
        return base64_encode(hash('sha512', $apiPass . $clientId . $apiUser . $rnd . $timeSpan, true));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function callback(array $payload, string $apiPass, string $clientId, string $apiUser): string
    {
        $payload['ClientId'] = $clientId;
        $payload['ApiUser'] = $apiUser;
        $names = array_filter(array_map('trim', explode(',', (string) ($payload['HashParameters'] ?? ''))));
        $values = [];
        foreach ($names as $name) {
            $values[] = $this->find($payload, $name);
        }

        return base64_encode(hash('sha512', $apiPass . implode('', $values), true));
    }

    public function verify(string $given, string $expected): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals($expected, $given);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function find(array $payload, string $needle): string
    {
        foreach ($payload as $key => $value) {
            if ((string) $key === $needle && !is_array($value)) {
                return (string) $value;
            }
            if (is_array($value)) {
                $found = $this->find($value, $needle);
                if ($found !== '') {
                    return $found;
                }
            }
        }

        return '';
    }
}
