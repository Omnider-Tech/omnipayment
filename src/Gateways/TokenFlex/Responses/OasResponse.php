<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Responses;

use OmniPayment\Gateways\TokenFlex\Support\TokenFlexJson;

final class OasResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly array $raw,
    ) {
    }

    public function succeeded(): bool
    {
        return TokenFlexJson::oasSucceeded($this->raw);
    }

    public function salesSucceeded(): bool
    {
        return TokenFlexJson::salesSucceeded($this->raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return TokenFlexJson::data($this->raw);
    }

    public function code(): ?string
    {
        return TokenFlexJson::code($this->raw);
    }

    public function message(): ?string
    {
        return TokenFlexJson::message($this->raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function sanitized(): array
    {
        return TokenFlexJson::sanitize($this->raw);
    }
}
