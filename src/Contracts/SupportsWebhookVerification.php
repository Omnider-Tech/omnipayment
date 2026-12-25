<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

interface SupportsWebhookVerification
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    public function verifyWebhook(array $payload, array $headers = []): array;
}
