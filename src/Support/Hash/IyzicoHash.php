<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

final class IyzicoHash
{
    public function authorization(string $apiKey, string $secretKey, string $uriPath, string $body, string $randomKey): string
    {
        $signature = hash_hmac('sha256', $randomKey . $uriPath . $body, $secretKey);
        $payload = 'apiKey:' . $apiKey . '&randomKey:' . $randomKey . '&signature:' . $signature;

        return 'IYZWSv2 ' . base64_encode($payload);
    }

    /**
     * @param list<mixed> $params
     */
    public function responseSignature(array $params, string $secretKey): string
    {
        $parts = [];
        foreach ($params as $param) {
            $parts[] = $param === null ? '' : (string) $param;
        }

        return hash_hmac('sha256', implode(':', $parts), $secretKey);
    }

    public function verify(string $expected, string $actual): bool
    {
        return $expected !== '' && $actual !== '' && hash_equals($expected, $actual);
    }

    public function uriPath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    public function randomKey(): string
    {
        return (string) (int) (microtime(true) * 1000) . bin2hex(random_bytes(4));
    }
}
