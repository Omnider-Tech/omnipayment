<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentRequest as PaymentRequestModel;
use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Installment;

final class InstallmentRequest
{
    /**
     * @return array<string, string>
     */
    public static function vftSearch(
        InstallmentQueryRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): array {
        try {
            Installment::assertVft($request->installment);
        } catch (\OmniPayment\Exceptions\GatewayException $e) {
            throw new QueryException($e->getMessage());
        }

        $clientIp = $request->clientIp;
        if ($clientIp === null || $clientIp === '') {
            throw new QueryException('clientIp is required for PayFlex VFTSearch.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'VFTSearch',
            'TransactionId' => ($request->transactionId !== null && $request->transactionId !== '')
                ? $request->transactionId
                : bin2hex(random_bytes(16)),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'CurrencyCode' => PayFlexCurrency::numericCode($request->currency),
            'NumberOfInstallments' => (string) $request->installment,
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'Expiry' => $request->card->expiryYyyyMm(),
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->card->cvv !== null && $request->card->cvv !== '') {
            $fields['Cvv'] = $request->card->cvv;
        }

        if ($request->order?->id) {
            $fields['OrderId'] = $request->order->id;
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public static function vftSale(
        PaymentRequestModel $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): array {
        try {
            Installment::assertVft($request->installment);
        } catch (\OmniPayment\Exceptions\GatewayException $e) {
            throw new PaymentException($e->getMessage());
        }

        if ($request->amount <= 0) {
            throw new PaymentException('PayFlex amount must be greater than 0.');
        }

        if ($request->isTokenPayment() || (($request->panCode ?? '') !== '') || (($request->customerNumber ?? '') !== '')) {
            throw new PaymentException('PayFlex VFTSale requires card details.');
        }

        $threeD = PaymentRequest::normalizeThreeD($request->eci, $request->cavv, $request->mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException('PayFlex non-secure VFTSale is disabled. Complete 3D Secure or set allow_non_secure.');
        }

        if ($threeD === null) {
            PaymentRequest::assertNonSecureCard($request->card);
        }

        if (!$request->card instanceof Card) {
            throw new PaymentException('Card details are required for PayFlex VFTSale.');
        }

        $clientIp = $request->clientIp ?? $request->customer?->ip;
        if ($clientIp === null || $clientIp === '') {
            throw new PaymentException('clientIp is required for PayFlex payments.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'VFTSale',
            'TransactionId' => ($request->transactionId !== null && $request->transactionId !== '')
                ? $request->transactionId
                : bin2hex(random_bytes(16)),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'CurrencyCode' => PayFlexCurrency::numericCode($request->currency),
            'NumberOfInstallments' => (string) $request->installment,
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'Expiry' => $request->card->expiryYyyyMm(),
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->card->cvv !== null && $request->card->cvv !== '') {
            $fields['Cvv'] = $request->card->cvv;
        }

        $holderName = $request->card->holderName ?? $request->customer?->name;
        if ($holderName !== null && $holderName !== '') {
            $fields['CardHoldersName'] = $holderName;
        }

        if ($request->order?->id) {
            $fields['OrderId'] = $request->order->id;
        }

        if ($request->order?->description) {
            $fields['OrderDescription'] = $request->order->description;
        }

        if ($threeD !== null) {
            $fields['ECI'] = $threeD['eci'];
            $fields['CAVV'] = $threeD['cavv'];
            $fields['MpiTransactionId'] = $threeD['mpiTransactionId'];
        }

        return $fields;
    }
}
