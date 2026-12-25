<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Ticket\Support;

use OmniPayment\Exceptions\GatewayException;

final class TicketJson
{
    /**
     * @return array<string, mixed>
     */
    public static function decode(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new GatewayException('Ticket returned invalid JSON.', ['body' => self::safeBody($raw)]);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function success(array $raw): bool
    {
        return in_array($raw['Success'] ?? null, [true, 1, '1'], true);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function paid(array $raw): bool
    {
        return in_array($raw['Status'] ?? null, [1, '1'], true);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function message(array $raw): ?string
    {
        $message = trim((string) ($raw['Message'] ?? $raw['message'] ?? ''));
        if ($message === '' || str_contains($message, '<') || mb_strlen($message) > 180) {
            return null;
        }
        if (preg_match('/(\\\\|\\.php\\b|Stack trace|Argument #\\d+)/', $message) === 1) {
            return null;
        }

        return $message;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['Password', 'Hash', 'password', 'hash'] as $secret) {
            if (array_key_exists($secret, $raw)) {
                $raw[$secret] = '[redacted]';
            }
        }

        return $raw;
    }

    public static function safeBody(string $body): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? '');
        $text = preg_replace('/"(?:MerchantNo|TerminalNo|Password|Hash|VposSalesUrl)"\s*:\s*"[^"]*"/', '"[redacted]"', $text) ?? $text;

        return mb_substr($text, 0, 240);
    }

    public static function isSalesUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && !str_contains($url, chr(92))
            && parse_url($url, PHP_URL_USER) === null
            && ($host === 'edenred.com.tr' || str_ends_with($host, '.edenred.com.tr'));
    }
}
