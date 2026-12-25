<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\CardVerificationException;
use OmniPayment\Models\Request\CardVerificationRequest as CardVerificationRequestModel;

final class CardVerificationRequest
{
    /**
     * @return array<string, string>
     */
    public static function toFields(
        CardVerificationRequestModel $request,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): array {
        $clientIp = $request->clientIp;
        if ($clientIp === null || $clientIp === '') {
            throw new CardVerificationException('clientIp is required for Vakıfbank CardTest.');
        }

        $cvv = $request->card->cvv ?? '';
        if ($cvv === '' || preg_match('/^\d{3,4}$/', $cvv) !== 1) {
            throw new CardVerificationException('CVV is required for Vakıfbank CardTest.');
        }

        $pan = preg_replace('/\D+/', '', $request->card->number) ?? '';
        if ($pan === '') {
            throw new CardVerificationException('Card number is required for Vakıfbank CardTest.');
        }

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'CardTest',
            'TransactionId' => ($request->transactionId !== null && $request->transactionId !== '')
                ? $request->transactionId
                : bin2hex(random_bytes(16)),
            'Pan' => $pan,
            'Expiry' => $request->card->expiryYyyyMm(),
            'Cvv' => $cvv,
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];
    }
}
