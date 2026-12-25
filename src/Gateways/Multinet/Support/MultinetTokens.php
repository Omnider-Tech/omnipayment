<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Support;

use DateTimeImmutable;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Multinet\Requests\LoginRequest;
use OmniPayment\Gateways\Multinet\Requests\RefreshTokenRequest;
use OmniPayment\Gateways\Multinet\Responses\LoginResponse;
use OmniPayment\Support\Http\HttpClient;

final class MultinetTokens
{
    private ?string $userToken = null;

    private ?string $refreshToken = null;

    private ?DateTimeImmutable $expiresAt = null;

    private ?DateTimeImmutable $refreshExpiresAt = null;

    /**
     * @param array<string, string> $endpoints
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly HttpClient $http,
        private readonly array $endpoints,
        private readonly array $config,
    ) {
        $static = trim((string) ($this->config['token'] ?? ''));
        if ($static !== '') {
            $this->userToken = $static;
        }
    }

    public function usesStaticToken(): bool
    {
        return trim((string) ($this->config['token'] ?? '')) !== '';
    }

    public function userToken(): string
    {
        if ($this->usesStaticToken()) {
            return (string) $this->userToken;
        }

        if ($this->userToken !== null && !$this->expired($this->expiresAt)) {
            return $this->userToken;
        }

        if ($this->refreshToken !== null && !$this->expired($this->refreshExpiresAt)) {
            try {
                $this->refresh();
                if ($this->userToken !== null) {
                    return $this->userToken;
                }
            } catch (GatewayException) {
                $this->clearSession();
            }
        }

        $this->login();

        return (string) $this->userToken;
    }

    public function invalidate(): void
    {
        if ($this->usesStaticToken()) {
            return;
        }

        $this->userToken = null;
        $this->expiresAt = null;
    }

    private function login(): void
    {
        $appToken = trim((string) ($this->config['app_token'] ?? ''));
        $email = trim((string) ($this->config['email'] ?? ''));
        $password = (string) ($this->config['password'] ?? '');
        if ($appToken === '' || $email === '' || $password === '') {
            throw new GatewayException('Multinet login requires app_token, email and password when token is not set.');
        }

        $raw = $this->post('login', LoginRequest::payload($appToken, $email, $password));
        $this->store(LoginResponse::fromRaw($raw));
    }

    private function refresh(): void
    {
        $appToken = trim((string) ($this->config['app_token'] ?? ''));
        if ($appToken === '' || $this->refreshToken === null) {
            throw new GatewayException('Multinet refresh requires app_token and a RefreshToken.');
        }

        $raw = $this->post('refresh', RefreshTokenRequest::payload($appToken, $this->refreshToken));
        if (MultinetJson::resultCode($raw) === '24912') {
            $this->clearSession();
            throw new GatewayException(MultinetJson::resultMessage($raw) ?: 'Multinet refresh token expired.', $raw);
        }

        $this->store(LoginResponse::fromRaw($raw));
    }

    private function store(LoginResponse $response): void
    {
        $this->userToken = $response->userToken;
        $this->refreshToken = $response->refreshToken;
        $this->expiresAt = $response->expiresAt ?? (new DateTimeImmutable())->modify('+3 years');
        $this->refreshExpiresAt = $response->refreshExpiresAt ?? (new DateTimeImmutable())->modify('+3 years');
    }

    private function clearSession(): void
    {
        $this->userToken = null;
        $this->refreshToken = null;
        $this->expiresAt = null;
        $this->refreshExpiresAt = null;
    }

    private function expired(?DateTimeImmutable $expiresAt): bool
    {
        if ($expiresAt === null) {
            return false;
        }

        return $expiresAt <= new DateTimeImmutable('+60 seconds');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $payload): array
    {
        $url = $this->endpoints[$endpoint] ?? '';
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Multinet endpoints must use HTTPS.');
        }

        $decoded = $this->http->postJson($url, $payload);
        if (array_is_list($decoded)) {
            throw new GatewayException('Multinet returned invalid JSON.', ['body' => $decoded]);
        }

        return $decoded;
    }
}
