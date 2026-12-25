<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Support;

use OmniPayment\Support\Currency;
use SimpleXMLElement;

final class PayForXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'PayforRequest'): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $element = $document->createElement($root);
        self::append($document, $element, $data);
        $document->appendChild($element);

        return (string) $document->saveXML();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $body): ?array
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return null;
        }

        if ($trimmed[0] === '{' || $trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        if (stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$element instanceof SimpleXMLElement) {
            return null;
        }

        return self::toArray($element);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isReadable(array $raw): bool
    {
        return isset($raw['ProcReturnCode']);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isHistoryReadable(array $raw): bool
    {
        return isset($raw['ProcReturnCode'])
            || isset($raw['PaymentRequestExtended'])
            || isset($raw['PaymentRequest']);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['Pan', 'pan', 'Cvv2', 'cvv2', 'UserPass', 'user_pass', 'merchant_pass', 'MerchantPass'] as $secret) {
            if (array_key_exists($secret, $raw)) {
                $raw[$secret] = '[redacted]';
            }
        }
        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = self::sanitize($value);
            }
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        return (string) ($raw['ProcReturnCode'] ?? '') === '00';
    }

    public static function amount(int $minor): string
    {
        return rtrim(rtrim(Currency::toDecimal($minor), '0'), '.') ?: '0';
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount)) {
            return null;
        }

        $text = trim((string) $amount);
        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        return Currency::toMinor($text);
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
     * @param array<string, mixed> $payload
     */
    public static function pick(array $payload, string $key): ?string
    {
        if (array_key_exists($key, $payload) && !is_array($payload[$key])) {
            return (string) $payload[$key];
        }

        $wanted = strtolower($key);
        foreach ($payload as $name => $value) {
            if (strtolower((string) $name) === $wanted && !is_array($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function append(\DOMDocument $document, \DOMNode $parent, array $data): void
    {
        foreach ($data as $key => $value) {
            $child = $document->createElement((string) $key);
            if (is_array($value)) {
                self::append($document, $child, $value);
            } else {
                $child->appendChild($document->createTextNode((string) $value));
            }
            $parent->appendChild($child);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function toArray(SimpleXMLElement $element): array
    {
        $result = [];
        foreach ($element->children() as $name => $child) {
            $value = $child->count() > 0 ? self::toArray($child) : trim((string) $child);
            if (array_key_exists($name, $result)) {
                if (!is_array($result[$name]) || !array_is_list($result[$name])) {
                    $result[$name] = [$result[$name]];
                }
                $result[$name][] = $value;
            } else {
                $result[$name] = $value;
            }
        }

        return $result;
    }
}
