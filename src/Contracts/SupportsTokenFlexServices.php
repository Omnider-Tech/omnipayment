<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

interface SupportsTokenFlexServices
{
    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array;

    /**
     * @return array<string, mixed>
     */
    public function eod(int $batchNo): array;

    /**
     * @return array<string, mixed>
     */
    public function batchSummary(int $batchNo): array;

    /**
     * @return array<string, mixed>
     */
    public function batchTransactions(int $batchNo): array;

    /**
     * @return array<string, mixed>
     */
    public function transactionsByDate(string $date, ?int $filterMerchantNo = null, ?int $filterTerminalNo = null): array;

    /**
     * @return array<string, mixed>
     */
    public function allTransactionsByDateRange(string $startDate, string $endDate): array;

    /**
     * @return array<string, mixed>
     */
    public function nonApplicationTransactions(
        string $startDate,
        string $endDate,
        int $filterMerchantNo,
        ?int $filterTerminalNo = null,
    ): array;
}
