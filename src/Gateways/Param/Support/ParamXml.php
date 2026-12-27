<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Param\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Param\ParamCurrency;
use OmniPayment\Support\Currency;
use SimpleXMLElement;

final class ParamXml
{
    /**
     * @param array<string, mixed> $fields
     * @param array<string, string>|null $header
     */
    public static function encode(string $operation, array $fields, string $xmlns, ?array $header = null): string
    {
        $document = new \DOMDocument('1.0', 'utf-8');
        $envelope = $document->createElementNS('http://schemas.xmlsoap.org/soap/envelope/', 'soap:Envelope');
        $envelope->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $envelope->setAttribute('xmlns:xsd', 'http://www.w3.org/2001/XMLSchema');
        if ($header !== null) {
            $soapHeader = $document->createElement('soap:Header');
            $security = $document->createElement('ServiceSecuritySoapHeader');
            $security->setAttribute('xmlns', $xmlns);
            self::append($document, $security, $header);
            $soapHeader->appendChild($security);
            $envelope->appendChild($soapHeader);
        }
        $body = $document->createElement('soap:Body');
        $op = $document->createElement($operation);
        $op->setAttribute('xmlns', $xmlns);
        self::append($document, $op, $fields);
        $body->appendChild($op);
        $envelope->appendChild($body);
        $document->appendChild($envelope);

        return (string) $document->saveXML();
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return [];
        }

        $stripped = preg_replace('/(<\/?)[\w-]+:/', '$1', $xml) ?? $xml;
        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($stripped, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$element instanceof SimpleXMLElement) {
            return [];
        }

        $decoded = self::toArray($element);

        return is_array($decoded['Body'] ?? null) ? $decoded['Body'] : $decoded;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public static function result(array $body, string $operation): array
    {
        $response = $body[$operation . 'Response'] ?? null;
        if (!is_array($response)) {
            return [];
        }
        $result = $response[$operation . 'Result'] ?? $response;

        return is_array($result) ? $result : [];
    }

    public static function currency(string $currency): ParamCurrency
    {
        $parsed = ParamCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Param currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    public static function installment(int $installment): string
    {
        return $installment > 1 ? (string) $installment : '1';
    }

    public static function paymentAmount(int $amount): string
    {
        return number_format($amount / 100, 2, ',', '');
    }

    public static function refundAmount(int $amount): string
    {
        return Currency::toDecimal($amount);
    }

    public static function amountToMinor(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || is_array($amount) || !is_numeric(str_replace(',', '.', (string) $amount))) {
            return null;
        }

        return Currency::toMinor(str_replace(',', '.', trim((string) $amount)));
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
     * @param array<string, mixed> $result
     */
    public static function sonuc(array $result): int
    {
        return (int) ($result['Sonuc'] ?? $result['TURKPOS_RETVAL_Sonuc'] ?? 0);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function append(\DOMDocument $document, \DOMElement $parent, array $data): void
    {
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $child = $document->createElement((string) $key);
            if (is_array($value)) {
                self::append($document, $child, $value);
            } else {
                $child->appendChild($document->createTextNode((string) $value));
            }
            $parent->appendChild($child);
        }
    }

    private static function toArray(SimpleXMLElement $element): mixed
    {
        $children = $element->children();
        if ($children->count() === 0) {
            return trim((string) $element);
        }

        $result = [];
        foreach ($children as $name => $child) {
            $value = self::toArray($child);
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
