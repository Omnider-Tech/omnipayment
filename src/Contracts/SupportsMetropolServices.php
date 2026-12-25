<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

interface SupportsMetropolServices
{
    /**
     * @return array<string, mixed>
     */
    public function usableWallets(string $cardNo): array;
}
