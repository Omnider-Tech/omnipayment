<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Support;

use SimpleXMLElement;

final class GarantiXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'GVPSRequest'): string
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
    public static function decode(string $xml): ?array
    {
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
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
        return self::responseCode($raw) !== null;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        return self::responseCode($raw) === '00';
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['Number', 'CVV2', 'cardnumber', 'cardcvv2', 'password', 'store_key'] as $secret) {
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
    public static function responseCode(array $raw): ?string
    {
        $transaction = $raw['Transaction'] ?? [];
        if (!is_array($transaction)) {
            return null;
        }

        $response = $transaction['Response'] ?? [];
        if (!is_array($response)) {
            return self::stringOrNull($response);
        }

        return self::stringOrNull($response['Code'] ?? null);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function responseMessage(array $raw): ?string
    {
        $transaction = is_array($raw['Transaction'] ?? null) ? $raw['Transaction'] : [];
        $response = is_array($transaction['Response'] ?? null) ? $transaction['Response'] : [];

        return self::stringOrNull($response['ErrorMsg'] ?? null)
            ?? self::stringOrNull($response['Message'] ?? null)
            ?? self::stringOrNull($response['SysErrMsg'] ?? null);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function orderInq(array $raw): array
    {
        $order = is_array($raw['Order'] ?? null) ? $raw['Order'] : [];
        $inq = $order['OrderInqResult'] ?? [];

        return is_array($inq) ? $inq : [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function retrefNum(array $raw): ?string
    {
        $inq = self::orderInq($raw);
        $transaction = is_array($raw['Transaction'] ?? null) ? $raw['Transaction'] : [];

        return self::stringOrNull($inq['RetrefNum'] ?? null)
            ?? self::stringOrNull($transaction['RetrefNum'] ?? null);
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

        if (!str_contains($text, '.')) {
            return (int) $text;
        }

        return (int) round(((float) $text) * 100);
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
