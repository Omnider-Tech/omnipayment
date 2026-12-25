<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\PointException;
use OmniPayment\Models\Request\PointQueryRequest;
use OmniPayment\Models\Request\PointSaleRequest;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class PointRequest
{
    /**
     * @return array<string, string>
     */
    public static function search(PointQueryRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        $clientIp = $request->clientIp;
        if ($clientIp === null || $clientIp === '') {
            throw new PointException('clientIp is required for Vakıfbank PointSearch.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'PointSearch',
            'TransactionId' => self::transactionId($request->transactionId),
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'Expiry' => $request->card->expiryYyyyMm(),
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->card->cvv !== null && $request->card->cvv !== '') {
            $fields['Cvv'] = $request->card->cvv;
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public static function sale(
        PointSaleRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): array {
        $threeD = PaymentRequest::normalizeThreeD($request->eci, $request->cavv, $request->mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException('Vakıfbank non-secure PointSale is disabled. Complete 3D Secure or set allow_non_secure.');
        }

        if ($threeD === null) {
            PaymentRequest::assertNonSecureCard($request->card);
        }

        if ($request->clientIp === null || $request->clientIp === '') {
            throw new PaymentException('clientIp is required for Vakıfbank payments.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'PointSale',
            'TransactionId' => self::transactionId($request->transactionId),
            'PointAmount' => Currency::toDecimal($request->amount),
            'PointCode' => $request->pointCode !== '' ? $request->pointCode : VakifbankCurrency::numericCode($request->currency),
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'Expiry' => $request->card->expiryYyyyMm(),
            'ClientIp' => $request->clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->card->cvv !== null && $request->card->cvv !== '') {
            $fields['Cvv'] = $request->card->cvv;
        }

        if ($request->order?->id) {
            $fields['OrderId'] = $request->order->id;
        }

        if ($threeD !== null) {
            $fields['ECI'] = $threeD['eci'];
            $fields['CAVV'] = $threeD['cavv'];
            $fields['MpiTransactionId'] = $threeD['mpiTransactionId'];
        }

        return $fields;
    }

    private static function transactionId(?string $transactionId): string
    {
        return ($transactionId !== null && $transactionId !== '')
            ? $transactionId
            : bin2hex(random_bytes(16));
    }
}
