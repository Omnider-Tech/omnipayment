<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\PaymentRequest as PaymentRequestModel;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Installment;

final class PaymentRequest
{
    /**
     * @return array<string, string>
     */
    public static function sale(
        PaymentRequestModel $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): array {
        self::assertInstallment($request->installment);
        if ($request->amount <= 0) {
            throw new PaymentException('PayFlex amount must be greater than 0.');
        }

        if ($request->isTokenPayment() || (($request->panCode ?? '') !== '') || (($request->customerNumber ?? '') !== '')) {
            return self::tokenSale($request, $merchantId, $password, $terminalNo);
        }

        $threeD = self::normalizeThreeD($request->eci, $request->cavv, $request->mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException('PayFlex non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }

        if ($threeD === null) {
            self::assertNonSecureCard($request->card);
        }

        $fields = self::financial('Sale', $request->amount, $request->currency, $request->card, $request->order?->id, $request->order?->description, $request->clientIp ?? $request->customer?->ip, $request->installment, $request->transactionId, $request->eci, $request->cavv, $request->mpiTransactionId, $merchantId, $password, $terminalNo, ($request->card !== null ? $request->card->holderName : null) ?? $request->customer?->name);

        return self::withSurcharge($fields, $request->surchargeAmount);
    }

    /**
     * @return array<string, string>
     */
    public static function auth(
        PreAuthRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): array {
        self::assertInstallment($request->installment);
        if ($request->amount <= 0) {
            throw new PaymentException('PayFlex amount must be greater than 0.');
        }

        $threeD = self::normalizeThreeD($request->eci, $request->cavv, $request->mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException('PayFlex non-secure pre-auth is disabled. Complete 3D Secure or set allow_non_secure.');
        }

        if ($threeD === null) {
            self::assertNonSecureCard($request->card);
        }

        return self::financial('Auth', $request->amount, $request->currency, $request->card, $request->order?->id, $request->order?->description, $request->clientIp ?? $request->customer?->ip, $request->installment, $request->transactionId, $request->eci, $request->cavv, $request->mpiTransactionId, $merchantId, $password, $terminalNo, ($request->card !== null ? $request->card->holderName : null) ?? $request->customer?->name);
    }

    /**
     * @return array<string, string>
     */
    private static function tokenSale(
        PaymentRequestModel $request,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): array {
        if (!$request->isTokenPayment()) {
            throw new PaymentException('PayFlex token sale requires PanCode and CustomerNumber.');
        }

        if ($request->card !== null) {
            throw new PaymentException('PayFlex token sale must not include card details.');
        }

        if ($request->isThreeDProvision()) {
            throw new PaymentException('PayFlex token sale does not use 3D Secure fields.');
        }

        $clientIp = $request->clientIp ?? $request->customer?->ip;
        if ($clientIp === null || $clientIp === '') {
            throw new PaymentException('clientIp is required for PayFlex payments.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Sale',
            'TransactionId' => ($request->transactionId !== null && $request->transactionId !== '')
                ? $request->transactionId
                : bin2hex(random_bytes(16)),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'CurrencyCode' => PayFlexCurrency::numericCode($request->currency),
            'PanCode' => (string) $request->panCode,
            'CustomerNumber' => (string) $request->customerNumber,
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->installment > 1) {
            $fields['NumberOfInstallments'] = (string) $request->installment;
        }

        if ($request->order?->id) {
            $fields['OrderId'] = $request->order->id;
        }

        if ($request->order?->description) {
            $fields['OrderDescription'] = $request->order->description;
        }

        return self::withSurcharge($fields, $request->surchargeAmount);
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private static function withSurcharge(array $fields, ?int $surchargeAmount): array
    {
        if ($surchargeAmount === null) {
            return $fields;
        }

        if ($surchargeAmount <= 0) {
            throw new PaymentException('PayFlex SurchargeAmount must be greater than 0.');
        }

        $fields['SurchargeAmount'] = (string) $surchargeAmount;

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private static function financial(
        string $type,
        int $amount,
        string $currency,
        mixed $card,
        ?string $orderId,
        ?string $orderDescription,
        ?string $clientIp,
        int $installment,
        ?string $transactionId,
        ?string $eci,
        ?string $cavv,
        ?string $mpiTransactionId,
        string $merchantId,
        string $password,
        string $terminalNo,
        ?string $holderName,
    ): array {
        $threeD = self::normalizeThreeD($eci, $cavv, $mpiTransactionId);

        if (!$card instanceof Card) {
            throw new PaymentException('Card details are required for PayFlex payments.');
        }

        if ($clientIp === null || $clientIp === '') {
            throw new PaymentException('clientIp is required for PayFlex payments.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => $type,
            'CurrencyAmount' => Currency::toDecimal($amount),
            'CurrencyCode' => PayFlexCurrency::numericCode($currency),
            'Pan' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'Expiry' => $card->expiryYyyyMm(),
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
            'TransactionId' => ($transactionId !== null && $transactionId !== '')
                ? $transactionId
                : bin2hex(random_bytes(16)),
        ];

        if ($card->cvv !== null && $card->cvv !== '') {
            $fields['Cvv'] = $card->cvv;
        }

        if ($holderName !== null && $holderName !== '') {
            $fields['CardHoldersName'] = $holderName;
        }

        if ($installment > 1) {
            $fields['NumberOfInstallments'] = (string) $installment;
        }

        if ($orderId !== null && $orderId !== '') {
            $fields['OrderId'] = $orderId;
        }

        if ($orderDescription !== null && $orderDescription !== '') {
            $fields['OrderDescription'] = $orderDescription;
        }

        if ($threeD !== null) {
            $fields['ECI'] = $threeD['eci'];
            $fields['CAVV'] = $threeD['cavv'];
            $fields['MpiTransactionId'] = $threeD['mpiTransactionId'];
        }

        return $fields;
    }

    /**
     * @return array{eci: string, cavv: string, mpiTransactionId: string}|null
     */
    public static function normalizeThreeD(?string $eci, ?string $cavv, ?string $mpiTransactionId): ?array
    {
        $hasAny = ($eci !== null && $eci !== '')
            || ($cavv !== null && $cavv !== '')
            || ($mpiTransactionId !== null && $mpiTransactionId !== '');

        if (!$hasAny) {
            return null;
        }

        if ($eci === null || $eci === '' || $cavv === null || $cavv === '' || $mpiTransactionId === null || $mpiTransactionId === '') {
            throw new PaymentException('PayFlex 3D Sale requires ECI, CAVV and MpiTransactionId.');
        }

        $normalizedEci = str_pad($eci, 2, '0', STR_PAD_LEFT);
        if (!in_array($normalizedEci, ['02', '05'], true)) {
            throw new PaymentException('PayFlex 3D Sale requires full secure ECI 02 or 05.');
        }

        return [
            'eci' => $normalizedEci,
            'cavv' => $cavv,
            'mpiTransactionId' => $mpiTransactionId,
        ];
    }

    public static function assertNonSecureCard(mixed $card): void
    {
        if (!$card instanceof Card) {
            throw new PaymentException('Card details are required for PayFlex non-secure sale.');
        }

        $cvv = $card->cvv ?? '';
        if ($cvv === '' || preg_match('/^\d{3,4}$/', $cvv) !== 1) {
            throw new PaymentException('CVV is required for PayFlex non-secure sale.');
        }
    }

    private static function assertInstallment(int $installment): void
    {
        try {
            Installment::assert($installment);
        } catch (\OmniPayment\Exceptions\GatewayException $e) {
            throw new PaymentException($e->getMessage());
        }
    }
}
