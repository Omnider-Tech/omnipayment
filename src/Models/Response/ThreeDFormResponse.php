<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

final class ThreeDFormResponse
{
    /**
     * @param array<string, string> $fields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $enrolled,
        public readonly string $status,
        public readonly ?string $acsUrl,
        public readonly ?string $paReq,
        public readonly ?string $md,
        public readonly string $verifyEnrollmentRequestId,
        public readonly string $html,
        public readonly array $fields = [],
        public readonly array $raw = [],
    ) {
    }
}
