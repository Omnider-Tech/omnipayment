<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\Http\HttpClient;
use SimpleXMLElement;

abstract class PayFlexBase
{
    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $endpoints
     */
    public function __construct(
        protected readonly array $config,
        protected readonly HttpClient $http,
        protected readonly array $endpoints,
    ) {
        foreach (['merchant_id', 'password', 'terminal_no'] as $required) {
            if (!isset($this->config[$required]) || $this->config[$required] === '') {
                throw new GatewayException("PayFlex config [{$required}] is required.");
            }
        }
    }

    protected function merchantId(): string
    {
        return (string) $this->config['merchant_id'];
    }

    protected function password(): string
    {
        return (string) $this->config['password'];
    }

    protected function terminalNo(): string
    {
        return (string) $this->config['terminal_no'];
    }

    /**
     * @param array<string, string> $fields
     */
    protected function toVposXml(array $fields): string
    {
        $xml = '<VposRequest>';
        foreach ($fields as $name => $value) {
            $xml .= '<' . $name . '>' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $name . '>';
        }
        $xml .= '</VposRequest>';

        return $xml;
    }

    /**
     * @return array<string, mixed>
     */
    protected function parseXml(string $xml): array
    {
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new GatewayException('Gateway returned invalid XML.', ['body' => $xml]);
        }

        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$element instanceof SimpleXMLElement) {
            throw new GatewayException('Gateway returned invalid XML.', ['body' => $xml]);
        }

        return $this->sanitizeParsed($this->xmlToArray($element));
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return array<array-key, mixed>
     */
    private function sanitizeParsed(array $raw): array
    {
        foreach (['Pan', 'PAN', 'pan', 'Cvv', 'CVV', 'Cvv2', 'CVV2', 'Password', 'MerchantPassword', 'ClientPassword'] as $secret) {
            unset($raw[$secret]);
        }

        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = $this->sanitizeParsed($value);
            }
        }

        return $raw;
    }

    /**
     * @return array<string, mixed>
     */
    private function xmlToArray(SimpleXMLElement $element): array
    {
        $result = [];

        foreach ($element->attributes() ?? [] as $attrName => $attrValue) {
            $result[(string) $attrName] = trim((string) $attrValue);
        }

        foreach ($this->xmlChildren($element) as $child) {
            $name = $child->getName();
            $hasNested = $child->count() > 0 || count($child->attributes() ?? []) > 0 || $this->xmlChildren($child)->count() > 0;
            $value = $hasNested ? $this->xmlToArray($child) : trim((string) $child);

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

    private function xmlChildren(SimpleXMLElement $element): SimpleXMLElement
    {
        $children = $element->children();
        if ($children->count() > 0) {
            return $children;
        }

        foreach ($element->getNamespaces(true) as $namespace) {
            $namespaced = $element->children($namespace);
            if ($namespaced->count() > 0) {
                return $namespaced;
            }
        }

        return $children;
    }
}
