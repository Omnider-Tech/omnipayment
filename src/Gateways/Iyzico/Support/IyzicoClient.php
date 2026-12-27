<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Support;

use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Support\Hash\IyzicoHash;
use OmniPayment\Support\Http\HttpClient;

final class IyzicoClient
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly IyzicoHash $hash,
        private readonly string $apiKey,
        private readonly string $secretKey,
        private readonly string $baseUrl,
    ) {
    }

    /**
     * @param array<string, mixed>|null $payload
     * @param class-string<GatewayException> $exception
     * @param array<string, string> $extraHeaders
     * @return array<string, mixed>
     */
    public function call(
        string $method,
        string $path,
        ?array $payload,
        string $exception,
        bool $signed = true,
        array $extraHeaders = [],
    ): array {
        $url = rtrim($this->baseUrl, '/') . $path;
        $this->assertHttps($url);

        $body = $payload === null ? '' : IyzicoJson::encode($payload);
        $headers = $extraHeaders + [
            'Accept' => 'application/json',
        ];
        if ($body !== '') {
            $headers['Content-Type'] = 'application/json';
        }

        if ($signed) {
            $randomKey = $this->hash->randomKey();
            $headers['Authorization'] = $this->hash->authorization(
                $this->apiKey,
                $this->secretKey,
                $this->hash->uriPath($url),
                $body,
                $randomKey,
            );
            $headers['x-iyzi-rnd'] = $randomKey;
        }

        try {
            $rawBody = $this->http->request($method, $url, $body, $headers);
        } catch (GatewayException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico HTTP request failed.', $e->context(), previous: $e);
        }

        if (trim($rawBody) === '') {
            return ['status' => 'success'];
        }

        $decoded = IyzicoJson::decode($rawBody);
        if ($decoded === null) {
            throw new $exception('iyzico response is unreadable; the result is uncertain.', ['_body' => $rawBody]);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    public function payPos(
        string $url,
        array $payload,
        string $secret,
        string $exception,
        string $mobile = '1',
        ?string $sessionKey = null,
    ): array {
        $this->assertHttps($url);
        $body = IyzicoJson::encode($payload);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if ($sessionKey !== null && $sessionKey !== '') {
            $headers['Session-Key'] = $sessionKey;
        } else {
            $headers['Authorization'] = 'Basic ' . $secret;
            $headers['PaynetMobile'] = $mobile;
        }

        try {
            $rawBody = $this->http->request('POST', $url, $body, $headers);
        } catch (GatewayException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico PayPos request failed.', $e->context(), previous: $e);
        }

        $decoded = IyzicoJson::decode($rawBody);
        if ($decoded === null) {
            throw new $exception('iyzico PayPos response is unreadable; the result is uncertain.', ['_body' => $rawBody]);
        }

        return $decoded;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('iyzico endpoints must use HTTPS.');
        }
    }
}
