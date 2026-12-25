<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class OpenBatchRequest
{
    public function __construct(
        public readonly ?string $terminalId = null,
    ) {
    }
}
