<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Gateways\Akbank\Support\AkbankIds;

final class ApiRequest
{
    /**
     * @param array<string, mixed>|null $transaction
     * @return array<string, mixed>
     */
    public static function payload(
        string $merchantSafeId,
        string $terminalSafeId,
        string $txnCode,
        string $orderId,
        ?string $subMerchantId = null,
        ?array $transaction = null,
    ): array {
        $data = [
            'terminal' => [
                'merchantSafeId' => $merchantSafeId,
                'terminalSafeId' => $terminalSafeId,
            ],
        ];

        if ($subMerchantId !== null && $subMerchantId !== '') {
            $data['subMerchant'] = ['subMerchantId' => $subMerchantId];
        }

        $data['version'] = '1.00';
        $data['requestDateTime'] = AkbankIds::requestDateTime();
        $data['randomNumber'] = AkbankIds::randomNumber();
        $data['txnCode'] = $txnCode;

        if ($transaction !== null) {
            $data['transaction'] = $transaction;
        }

        $data['order'] = ['orderId' => $orderId];

        return $data;
    }
}
