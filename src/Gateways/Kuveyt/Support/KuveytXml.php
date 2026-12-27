<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Kuveyt\KuveytCurrency;
use SimpleXMLElement;

final class KuveytXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'KuveytTurkVPosMessage'): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $element = $document->createElement($root);
        self::append($document, $element, $data);
        $document->appendChild($element);

        return (string) $document->saveXML();
    }

    /**
     * @param array<string, mixed> $request
     */
    public static function encodeSoap(string $operation, array $request): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $envelope = $document->createElementNS('http://schemas.xmlsoap.org/soap/envelope/', 'soapenv:Envelope');
        $envelope->setAttribute('xmlns:ser', 'http://boa.net/BOA.Integration.VirtualPos/Service');
        $body = $document->createElement('soapenv:Body');
        $op = $document->createElement('ser:' . $operation);
        $req = $document->createElement('ser:request');
        self::appendSoap($document, $req, $request);
        $op->appendChild($req);
        $body->appendChild($op);
        $envelope->appendChild($body);
        $document->appendChild($envelope);

        return (string) $document->saveXML();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function decode(string $xml): ?array
    {
        $xml = trim($xml);
        if ($xml === '') {
            return null;
        }

        if (str_contains($xml, '%3C') || str_contains($xml, '%3c')) {
            $xml = urldecode($xml);
        }

        $xml = str_replace('&#x0;', '', $xml);
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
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

    public static function currency(string $currency): string
    {
        $parsed = KuveytCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Kuveyt currency [{$currency}] is not supported.");
        }

        return $parsed->numeric();
    }

    public static function installment(int $installment): string
    {
        return $installment > 1 ? (string) $installment : '0';
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function responseCode(array $raw): ?string
    {
        return self::stringOrNull($raw['ResponseCode'] ?? null);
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

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount) || !is_numeric($amount)) {
            return null;
        }

        return (int) $amount;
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
     * @param array<string, mixed> $data
     */
    private static function appendSoap(\DOMDocument $document, \DOMNode $parent, array $data): void
    {
        foreach ($data as $key => $value) {
            $child = $document->createElement('ser:' . $key);
            if (is_array($value)) {
                self::appendSoap($document, $child, $value);
            } elseif (is_bool($value)) {
                $child->appendChild($document->createTextNode($value ? 'true' : 'false'));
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
        $dom = dom_import_simplexml($element);
        if (!$dom instanceof \DOMElement) {
            return [];
        }

        $result = [];
        $hasElement = false;
        foreach ($dom->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            $hasElement = true;
            $child = simplexml_import_dom($node);
            if (!$child instanceof SimpleXMLElement) {
                continue;
            }

            $name = $node->localName;
            if ($name === null || $name === '') {
                continue;
            }
            $value = self::hasElementChildren($node) ? self::toArray($child) : trim((string) $child);
            if (array_key_exists($name, $result)) {
                if (!is_array($result[$name]) || !array_is_list($result[$name])) {
                    $result[$name] = [$result[$name]];
                }
                $result[$name][] = $value;
            } else {
                $result[$name] = $value;
            }
        }

        if (!$hasElement && trim((string) $element) !== '') {
            return ['_text' => trim((string) $element)];
        }

        return $result;
    }

    private static function hasElementChildren(\DOMElement $element): bool
    {
        foreach ($element->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                return true;
            }
        }

        return false;
    }
}
