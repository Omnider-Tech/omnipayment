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

    /**
     * @param array<string, mixed> $payload
     */
    public function webhookSignature(array $payload, string $secretKey, ?string $merchantId = null): string
    {
        $eventType = $this->scalar($payload, 'iyziEventType');
        if ($eventType === '') {
            $eventType = $this->scalar($payload, 'eventType');
        }
        if (str_starts_with($eventType, 'subscription.')) {
            $message = $this->scalar($payload, 'merchantId', $merchantId ?? '')
                . $secretKey
                . $eventType
                . $this->scalar($payload, 'subscriptionReferenceCode')
                . $this->scalar($payload, 'orderReferenceCode')
                . $this->scalar($payload, 'customerReferenceCode');
        } elseif ($this->scalar($payload, 'token') !== '') {
            $message = $secretKey
                . $eventType
                . $this->scalar($payload, 'iyziPaymentId')
                . $this->scalar($payload, 'token')
                . $this->scalar($payload, 'paymentConversationId')
                . $this->scalar($payload, 'status');
        } else {
            $paymentId = $this->scalar($payload, 'paymentId');
            if ($paymentId === '') {
                $paymentId = $this->scalar($payload, 'iyziPaymentId');
            }
            $message = $secretKey
                . $eventType
                . $paymentId
                . $this->scalar($payload, 'paymentConversationId')
                . $this->scalar($payload, 'status');
        }

        return hash_hmac('sha256', $message, $secretKey);
    }

    /**
     * @param array<string, mixed> $headers
     */
    public function webhookHeader(array $headers): string
    {
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) !== 'x-iyz-signature-v3') {
                continue;
            }
            if (is_array($value)) {
                $value = $value[0] ?? '';
            }

            return is_scalar($value) ? trim((string) $value) : '';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function scalar(array $payload, string $key, string $fallback = ''): string
    {
        $value = $payload[$key] ?? null;
        if (!is_scalar($value)) {
            return $fallback;
        }

        $text = trim((string) $value);

        return $text !== '' ? $text : $fallback;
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
