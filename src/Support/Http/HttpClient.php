<?php

declare(strict_types=1);

namespace OmniPayment\Support\Http;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use OmniPayment\Exceptions\GatewayException;

final class HttpClient
{
    private GuzzleClient $guzzle;

    /**
     * @param array{timeout?: float, guzzle?: GuzzleClient} $options
     */
    public function __construct(array $options = [])
    {
        $this->guzzle = $options['guzzle'] ?? new GuzzleClient([
            'timeout' => $options['timeout'] ?? 30.0,
            'http_errors' => false,
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    public function post(string $url, string $body, array $headers = []): string
    {
        return $this->request('POST', $url, $body, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, string $body = '', array $headers = []): string
    {
        try {
            $options = [
                'headers' => $headers + [
                    'User-Agent' => 'omnipayment-php/0.1.0',
                    'Accept' => '*/*',
                ],
            ];
            if ($body !== '' || !in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
                $options['body'] = $body;
            }

            $response = $this->guzzle->request($method, $url, $options);
        } catch (GuzzleException $e) {
            throw new GatewayException('HTTP request failed: ' . $e->getMessage(), previous: $e);
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw new GatewayException("Gateway HTTP request failed with status {$status}.", [
                'status' => $status,
                'body' => $raw,
            ]);
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function postJson(string $url, array $payload): array
    {
        $raw = $this->post($url, json_encode($payload, JSON_THROW_ON_ERROR), [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new GatewayException('Gateway returned invalid JSON.', ['body' => $raw]);
        }

        return $decoded;
    }

    public function postXml(string $url, string $xml): string
    {
        return $this->post($url, $xml, [
            'Content-Type' => 'application/xml',
            'Accept' => 'application/xml',
        ]);
    }

    /**
     * @param array<string, string> $fields
     */
    public function postForm(string $url, array $fields): string
    {
        return $this->post($url, http_build_query($fields), [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/xml, text/xml, */*',
        ]);
    }

    public function postPrmstr(string $url, string $xml): string
    {
        return $this->post($url, 'prmstr=' . $xml, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/xml, text/xml, */*',
        ]);
    }

    public function postSoap(string $url, string $xml, string $soapAction): string
    {
        return $this->post($url, $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'text/xml, application/xml, */*',
            'SOAPAction' => '"' . $soapAction . '"',
        ]);
    }
}
