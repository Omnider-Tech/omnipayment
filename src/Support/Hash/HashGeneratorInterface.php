<?php

declare(strict_types=1);

namespace OmniPayment\Support\Hash;

interface HashGeneratorInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function generate(array $payload): string;

    /**
     * @param array<string, mixed> $payload
     */
    public function verify(array $payload, string $expected): bool;
}
