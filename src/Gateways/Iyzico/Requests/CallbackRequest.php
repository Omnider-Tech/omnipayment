<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly array $raw,
        public readonly ?string $token,
        public readonly ?string $status,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        $payload = $request->payload;
        $token = IyzicoJson::stringOrNull($payload['token'] ?? $request->requestId);

        return new self(
            raw: $payload,
            token: $token,
            status: IyzicoJson::stringOrNull($payload['status'] ?? null),
        );
    }

    public function assertToken(): string
    {
        if ($this->token === null) {
            throw new VerificationException('iyzico callback token is required.');
        }

        return $this->token;
    }
}
