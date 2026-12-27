<?php

declare(strict_types=1);

namespace OmniPayment\Support;

final class SensitiveDataSanitizer
{
    public const REDACTED = '[redacted]';

    /** @var list<string> */
    private const CVV_KEYS = [
        'cvv',
        'cvc',
        'cv2',
        'cvv2',
        'cvc2',
        'cvv2val',
        'cvc2val',
        'cvcno',
        'cvccode',
        'securitycode',
        'cardcvv',
        'cardcvc',
    ];

    /** @var list<string> */
    private const SECRET_KEYS = [
        'pan',
        'pancode',
        'cardnumber',
        'cardno',
        'ccno',
        'ccnumber',
        'creditcard',
        'creditcardno',
        'creditcardnumber',
        'password',
        'merchantpassword',
        'merchantpass',
        'userpassword',
        'apipassword',
        'applicationpwd',
        'storekey',
        'apikey',
        'secretkey',
        'secret',
        'clientsecret',
        'appsecret',
        'merchantkey',
        'merchantsalt',
        'accesstoken',
        'refreshtoken',
        'authorization',
        'authheader',
    ];

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function context(array $context): array
    {
        $sanitized = [];
        foreach (self::data($context, true) as $key => $value) {
            $sanitized[(string) $key] = $value;
        }

        return $sanitized;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public static function data(array $data, bool $dropCvv = true): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $name = (string) $key;
            if ($dropCvv && self::isCvvKey($name)) {
                continue;
            }

            if (self::isSecretKey($name) || self::isPanNumberKey($name, $value)) {
                $sanitized[$key] = self::REDACTED;
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::data($value, $dropCvv);
                continue;
            }

            if (is_string($value)) {
                $safe = self::text($value);
                if ($safe === null) {
                    continue;
                }
                $sanitized[$key] = $safe;
                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    public static function text(string $value): ?string
    {
        if ($value === '') {
            return '';
        }

        if (str_contains($value, "\0") || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                try {
                    return json_encode(self::data($decoded), JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    return null;
                }
            }
        }

        if (self::looksLikeXml($trimmed)) {
            $sanitizedXml = self::xml($value);
            if ($sanitizedXml === null) {
                return null;
            }
            $value = $sanitizedXml;
        } elseif (self::looksLikeForm($trimmed)) {
            $sanitizedForm = self::form($value);
            if ($sanitizedForm === null) {
                return null;
            }
            $value = $sanitizedForm;
        }

        $value = self::redactPatterns($value);
        if (self::containsCvv($value) || self::containsUnredactedSecret($value)) {
            return null;
        }

        return $value;
    }

    public static function xml(string $xml): ?string
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$element instanceof \SimpleXMLElement) {
            $fallback = self::redactPatterns($xml);

            return (self::containsCvv($fallback) || self::containsUnredactedSecret($fallback)) ? null : $fallback;
        }

        $sanitized = preg_replace_callback(
            '/<([A-Za-z_][\w:.-]*)(\s[^>]*)?>([^<]*)<\/\1>/',
            static function (array $match): string {
                $tag = $match[1];
                $attrs = $match[2];
                $content = $match[3];
                if (self::isCvvKey($tag)) {
                    return '';
                }
                if (self::isSecretKey($tag) || self::isPanNumberKey($tag, $content)) {
                    return '<' . $tag . $attrs . '>' . self::REDACTED . '</' . $tag . '>';
                }

                return $match[0];
            },
            $xml,
        );

        if (!is_string($sanitized)) {
            return null;
        }

        $sanitized = self::redactPatterns($sanitized);

        return (self::containsCvv($sanitized) || self::containsUnredactedSecret($sanitized)) ? null : $sanitized;
    }

    public static function form(string $body): ?string
    {
        $parsed = [];
        parse_str($body, $parsed);
        if ($parsed === []) {
            $fallback = self::redactPatterns($body);

            return (self::containsCvv($fallback) || self::containsUnredactedSecret($fallback)) ? null : $fallback;
        }

        $sanitized = self::data($parsed);
        $encoded = [];
        foreach ($sanitized as $key => $value) {
            if (is_array($value)) {
                return null;
            }
            $encoded[(string) $key] = is_scalar($value) || $value === null ? (string) $value : '';
        }

        return http_build_query($encoded);
    }

    public static function isCvvKey(string $key): bool
    {
        return in_array(self::normalizeKey($key), self::CVV_KEYS, true);
    }

    public static function isSecretKey(string $key): bool
    {
        return in_array(self::normalizeKey($key), self::SECRET_KEYS, true);
    }

    private static function isPanNumberKey(string $key, mixed $value): bool
    {
        if (self::normalizeKey($key) !== 'number' || !is_scalar($value)) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return strlen($digits) >= 13 && strlen($digits) <= 19;
    }

    private static function normalizeKey(string $key): string
    {
        $normalized = strtolower($key);
        $normalized = preg_replace('/[^a-z0-9]+/', '', $normalized) ?? $normalized;
        if (str_contains($normalized, ':')) {
            $normalized = substr($normalized, (int) strrpos($normalized, ':') + 1);
        }

        return $normalized;
    }

    private static function looksLikeXml(string $value): bool
    {
        return str_starts_with($value, '<');
    }

    private static function looksLikeForm(string $value): bool
    {
        return str_contains($value, '=') && !str_contains($value, '<') && !str_starts_with($value, '{') && !str_starts_with($value, '[');
    }

    private static function redactPatterns(string $value): string
    {
        $value = preg_replace('/\b(?:\d[ -]*?){13,19}\b/', self::REDACTED, $value) ?? $value;
        $value = preg_replace('/(authorization\s*[:=]\s*)(\S+)/i', '$1' . self::REDACTED, $value) ?? $value;
        $value = preg_replace('/((?:password|store[_-]?key|api[_-]?key|secret[_-]?key|access[_-]?token)\s*[:=]\s*)([^\s&"\']+)/i', '$1' . self::REDACTED, $value) ?? $value;
        $value = preg_replace('/((?:cvv2?|cvc2?|cv2)\s*[:=]\s*)([^\s&"\']+)/i', '$1', $value) ?? $value;

        return $value;
    }

    private static function containsCvv(string $value): bool
    {
        return preg_match('/(?:cvv2?|cvc2?|cv2)\s*[:=]\s*[^\s&"\']+/i', $value) === 1
            || preg_match('/<(?:[\w]+:)?(?:cvv2?|cvc2?|cv2|cvv2val)[^>]*>\s*[^<\s]+/i', $value) === 1;
    }

    private static function containsUnredactedSecret(string $value): bool
    {
        return preg_match('/<(?:[\w]+:)?(?:pan|cardnumber|password|merchantpassword|storekey)\b[^>]*>\s*(?!\[redacted\])[^<\s]+/i', $value) === 1;
    }
}
