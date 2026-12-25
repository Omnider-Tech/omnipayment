<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

interface SupportsBinQuery
{
    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array;
}
