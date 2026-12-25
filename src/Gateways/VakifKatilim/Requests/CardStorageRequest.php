<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Models\Card;
use OmniPayment\Support\Hash\VakifKatilimHash;

final class CardStorageRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function save(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        Card $card,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        $holderName = trim((string) ($card->holderName ?? ''));
        if ($holderName === '') {
            throw new TokenizationException('Vakıf Katılım card storage requires card holder name.');
        }
        if (trim((string) ($card->cvv ?? '')) === '') {
            throw new TokenizationException('Vakıf Katılım card storage requires CVV.');
        }

        $data = self::account($merchantId, $customerId, $userName, $subMerchantId, $password, $hash) + [
            'CardNumber' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'CardExpireDateYear' => substr($card->expiryYyMm(), 0, 2),
            'CardExpireDateMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'CardCVV2' => (string) $card->cvv,
            'CardHolderName' => $holderName,
        ];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function select(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $cardGuid,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        if (trim($cardGuid) === '') {
            throw new TokenizationException('Vakıf Katılım CardGuid is required.');
        }

        return self::account($merchantId, $customerId, $userName, $subMerchantId, $password, $hash) + [
            'CardGuid' => trim($cardGuid),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function selectAll(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $beginDate,
        string $endDate,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        return self::account($merchantId, $customerId, $userName, $subMerchantId, $password, $hash) + [
            'BeginDate' => $beginDate,
            'EndDate' => $endDate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function account(
        string $merchantId,
        string $customerId,
        string $userName,
        string $subMerchantId,
        string $password,
        VakifKatilimHash $hash,
    ): array {
        return [
            'HashData' => $hash->generateApi($merchantId, '', '', $userName, $password),
            'MerchantId' => $merchantId,
            'SubMerchantId' => $subMerchantId,
            'CustomerId' => $customerId,
            'UserName' => $userName,
            'HashPassword' => $hash->hashedPassword($password),
        ];
    }
}
