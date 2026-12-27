<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Pluxee\Support;

use OmniPayment\Exceptions\GatewayException;

final class PluxeeXml
{
    public const LOGIN_NS = 'http://www.sodexopayment.com/LoginService/2019/04';

    public const PAYMENT_NS = 'http://www.sodexopayment.com/PaymentService/2019/04';

    public const LOGIN_MODEL_NS = 'http://schemas.datacontract.org/2004/07/SodexoPayment.Common.Model.Login';

    public const PAYMENT_MODEL_NS = 'http://schemas.datacontract.org/2004/07/SodexoPayment.Common.Model.Payment';

    /**
     * @param array<string, scalar|null> $fields
     */
    public static function envelope(
        string $serviceNs,
        string $modelNs,
        string $operation,
        string $parameter,
        array $fields,
    ): string {
        $elements = '';
        foreach ($fields as $name => $value) {
            if ($value === null) {
                continue;
            }
            $elements .= '<sod:' . $name . '>' . htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</sod:' . $name . '>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"'
            . ' xmlns:ns="' . $serviceNs . '"'
            . ' xmlns:sod="' . $modelNs . '">'
            . '<soapenv:Header/>'
            . '<soapenv:Body>'
            . '<ns:' . $operation . '>'
            . '<ns:' . $parameter . '>' . $elements . '</ns:' . $parameter . '>'
            . '</ns:' . $operation . '>'
            . '</soapenv:Body>'
            . '</soapenv:Envelope>';
    }

    /**
     * @return array<string, string|null>
     */
    public static function result(string $xml, string $resultName): array
    {
        $xml = trim($xml);
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new GatewayException('Pluxee SOAP response is unreadable.', ['_body' => $xml, 'noResponse' => true]);
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($loaded === false) {
            throw new GatewayException('Pluxee SOAP response is unreadable.', ['_body' => $xml, 'noResponse' => true]);
        }
        $xpath = new \DOMXPath($document);
        $faults = $xpath->query('//*[local-name()="Fault"]');
        if ($faults !== false && $faults->length > 0) {
            $faultText = $xpath->query('//*[local-name()="faultstring"]');
            $faultNode = ($faultText !== false && $faultText->length > 0) ? $faultText->item(0) : null;
            $message = $faultNode instanceof \DOMNode
                ? trim($faultNode->textContent)
                : 'Pluxee SOAP fault.';
            throw new GatewayException($message !== '' ? $message : 'Pluxee SOAP fault.', ['_body' => $xml]);
        }
        $results = $xpath->query('//*[local-name()="' . $resultName . '"]');
        if ($results === false || $results->length === 0) {
            throw new GatewayException('Pluxee SOAP result is missing.', ['_body' => $xml, 'noResponse' => true]);
        }
        $result = [];
        $element = $results->item(0);
        if (!$element instanceof \DOMElement) {
            throw new GatewayException('Pluxee SOAP result is missing.', ['_body' => $xml, 'noResponse' => true]);
        }
        foreach ($element->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $nil = $child->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'nil');
            $result[$child->localName] = $nil === 'true' ? null : trim($child->textContent);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $result
     */
    public static function code(array $result): int
    {
        $value = $result['ResultCode'] ?? null;
        if ($value === null || $value === '') {
            return -1;
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $result
     */
    public static function message(array $result): ?string
    {
        $text = trim((string) ($result['ResultMessage'] ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    public static function sanitize(array $result): array
    {
        foreach (['Token', 'TxnCode', 'Password', 'WsToken'] as $secret) {
            if (array_key_exists($secret, $result) && $result[$secret] !== null && $result[$secret] !== '') {
                $result[$secret] = '[redacted]';
            }
        }

        return $result;
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
