<?php

declare(strict_types=1);

namespace OmniPayment\Support\Http;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\SensitiveDataSanitizer;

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
            'verify' => true,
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
            throw new GatewayException("Gateway HTTP request failed with status {$status}.", self::errorContext($status, $raw));
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<mixed>
     */
    public function postJson(string $url, array $payload): array
    {
        $raw = $this->post($url, json_encode($payload, JSON_THROW_ON_ERROR), [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || self::isJsonList($raw, $decoded)) {
            throw new GatewayException('Gateway returned invalid JSON.', self::bodyContext($raw));
        }

        return $decoded;
    }

    /**
     * @param array<mixed> $decoded
     */
    private static function isJsonList(string $raw, array $decoded): bool
    {
        return array_is_list($decoded) && !($decoded === [] && str_starts_with(trim($raw), '{'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function errorContext(int $status, string $raw): array
    {
        $context = ['status' => $status];
        $safeBody = SensitiveDataSanitizer::text($raw);
        if ($safeBody !== null) {
            $context['body'] = $safeBody;
        }

        return $context;
    }

    /**
     * @return array<string, mixed>
     */
    private static function bodyContext(string $raw): array
    {
        $safeBody = SensitiveDataSanitizer::text($raw);

        return $safeBody === null ? [] : ['body' => $safeBody];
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
