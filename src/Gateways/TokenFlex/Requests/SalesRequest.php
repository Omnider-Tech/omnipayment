<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex\Requests;

final class SalesRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function payload(
        int $referenceId,
        int $merchantNo,
        int $terminalNo,
        int $serviceId,
        int $amount,
        int $mediaType,
        string $mediaData,
        ?string $cashierInfo = null,
        ?int $applicationId = null,
        ?bool $useStoredCard = null,
        ?string $balanceTransferId = null,
        bool $withConfirm = false,
    ): array {
        $payload = [
            'ReferenceId' => $referenceId,
            'MerchantNo' => $merchantNo,
            'TerminalNo' => $terminalNo,
            'ServiceId' => $serviceId,
            'TransactionAmount' => $amount,
            'SalesMediaType' => $mediaType,
            'SalesMediaData' => $mediaData,
        ];

        if ($cashierInfo !== null && $cashierInfo !== '') {
            $payload['CashierInfo'] = $cashierInfo;
        }

        if ($mediaType === 6 && $applicationId !== null) {
            $payload['ApplicationId'] = $applicationId;
        }

        if ($useStoredCard !== null) {
            $payload['UseStoredCard'] = $useStoredCard;
        }

        if ($withConfirm && $balanceTransferId !== null && $balanceTransferId !== '') {
            $payload['BalanceTransferId'] = $balanceTransferId;
        }

        return $payload;
    }
}
