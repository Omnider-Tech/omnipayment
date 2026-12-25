<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\Currency;
use SimpleXMLElement;

final class NestPayXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'CC5Request'): string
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
        return isset($raw['Response']) || isset($raw['ProcReturnCode']);
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isQueryReadable(array $raw): bool
    {
        $extra = $raw['Extra'] ?? null;

        return is_array($extra) && $extra !== [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isSuccessful(array $raw): bool
    {
        return (string) ($raw['Response'] ?? '') === 'Approved'
            && (string) ($raw['ProcReturnCode'] ?? '') === '00';
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitize(array $raw): array
    {
        foreach (['Number', 'Cvv2Val', 'pan', 'cv2', 'Password', 'password'] as $secret) {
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
     * @return array<string, string>
     */
    public static function extra(array $raw): array
    {
        $extra = $raw['Extra'] ?? [];
        if (!is_array($extra)) {
            return [];
        }

        $fields = [];
        foreach ($extra as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            $fields[(string) $key] = trim((string) $value);
        }

        $orderStatus = $fields['ORDERSTATUS'] ?? '';
        if (str_contains($orderStatus, ':')) {
            foreach (self::parseOrderStatus($orderStatus) as $key => $value) {
                if (!isset($fields[$key]) || $fields[$key] === '') {
                    $fields[$key] = $value;
                }
            }
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public static function parseOrderStatus(string $value): array
    {
        $fields = [];
        foreach (preg_split('/\s+/', trim($value)) ?: [] as $pair) {
            if (!str_contains($pair, ':')) {
                continue;
            }
            [$key, $item] = explode(':', $pair, 2);
            $fields[$key] = $item;
        }

        return $fields;
    }

    public static function amountToMinor(mixed $amount, bool $minorUnits): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount)) {
            return null;
        }

        $text = trim((string) $amount);
        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        if ($minorUnits && !str_contains($text, '.')) {
            return (int) $text;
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

        if ($result === [] && trim((string) $element) !== '') {
            throw new GatewayException('NestPay returned unexpected XML.');
        }

        return $result;
    }
}
