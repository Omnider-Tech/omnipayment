<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Models\Request\CampaignQueryRequest;

final class CampaignRequest
{
    /**
     * @return array<string, string>
     */
    public static function search(
        ?CampaignQueryRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): array {
        $transactionId = $request?->transactionId;

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'CampaignSearch',
            'TransactionId' => ($transactionId !== null && $transactionId !== '')
                ? $transactionId
                : bin2hex(random_bytes(16)),
        ];
    }
}
