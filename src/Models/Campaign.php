<?php

declare(strict_types=1);

namespace OmniPayment\Models;

final class Campaign
{
    public function __construct(
        public readonly string $description,
    ) {
    }
}
