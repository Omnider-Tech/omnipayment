<?php

declare(strict_types=1);

namespace OmniPayment\Exceptions;

use OmniPayment\Support\SensitiveDataSanitizer;
use RuntimeException;

class GatewayException extends RuntimeException
{
    /** @var array<string, mixed> */
    private readonly array $context;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        array $context = [],
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        $this->context = SensitiveDataSanitizer::context($context);
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
