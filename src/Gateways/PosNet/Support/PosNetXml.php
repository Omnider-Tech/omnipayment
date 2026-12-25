<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNet\Support;

use SimpleXMLElement;

final class PosNetXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'posnetRequest'): string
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
     * @param array<string, mixed> $payload
     */
    public static function pick(array $payload, string $key): ?string
    {
        if (array_key_exists($key, $payload) && (is_scalar($payload[$key]) || $payload[$key] === null)) {
            $value = trim((string) $payload[$key]);

            return $value === '' ? null : $value;
        }

        $wanted = strtolower($key);
        foreach ($payload as $name => $value) {
            if (strtolower((string) $name) !== $wanted || is_array($value)) {
                continue;
            }
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
        }

        return null;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if (!is_scalar($value) && $value !== null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isApproved(array $raw): bool
    {
        return self::pick($raw, 'approved') === '1' || self::pick($raw, 'approved') === '2';
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['ccno', 'cvc', 'mac', 'posnetData', 'posnetData2', 'digest', 'BankPacket', 'MerchantPacket', 'Sign'] as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] !== null && $raw[$key] !== '') {
                $raw[$key] = '[redacted]';
            }
        }

        return $raw;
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
