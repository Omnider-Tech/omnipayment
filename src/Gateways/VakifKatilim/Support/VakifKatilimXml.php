<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimCurrency;
use SimpleXMLElement;

final class VakifKatilimXml
{
    /**
     * @param array<string, mixed> $data
     */
    public static function encode(array $data, string $root = 'VPosMessageContract'): string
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
        $xml = trim($xml);
        if ($xml === '') {
            return null;
        }

        $xml = str_replace(['&#x0;', ' encoding="utf-16"'], '', $xml);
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
        $parsed = VakifKatilimCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new GatewayException("Vakıf Katılım currency [{$currency}] is not supported.");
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
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function orderContract(array $raw): array
    {
        $orderData = $raw['VPosOrderData'] ?? [];
        if (!is_array($orderData)) {
            return [];
        }

        $contract = $orderData['OrderContract'] ?? [];
        if (!is_array($contract)) {
            return [];
        }

        if (array_is_list($contract) && isset($contract[0]) && is_array($contract[0])) {
            return $contract[0];
        }

        return $contract;
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    public static function orderContracts(array $raw): array
    {
        $orderData = $raw['VPosOrderData'] ?? [];
        if (!is_array($orderData)) {
            return [];
        }

        $contract = $orderData['OrderContract'] ?? [];
        if (!is_array($contract) || $contract === []) {
            return [];
        }

        if (array_is_list($contract)) {
            $list = [];
            foreach ($contract as $item) {
                if (is_array($item)) {
                    $list[] = $item;
                }
            }

            return $list;
        }

        return [$contract];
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

        $text = str_replace(',', '.', trim((string) $amount));
        if (str_contains($text, '.')) {
            return (int) round(((float) $text) * 100);
        }

        return (int) $text;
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
