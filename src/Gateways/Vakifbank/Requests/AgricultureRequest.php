<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\AgricultureException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Models\AgricultureInstallment;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\AgricultureCardRequest;
use OmniPayment\Models\Request\AgricultureFlexRefundRequest;
use OmniPayment\Models\Request\AgricultureFlexSaleRequest;
use OmniPayment\Models\Request\AgricultureSaleRequest;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class AgricultureRequest
{
    public static function sale(
        AgricultureSaleRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): string {
        if ($request->maturityPeriod < 1 || $request->frequency < 1) {
            throw new AgricultureException('Vakıfbank TKSale requires MaturityPeriod and Frequency.');
        }

        $fields = self::cardSaleFields(
            'TKSale',
            $request->amount,
            $request->currency,
            $request->card,
            $request->clientIp,
            $request->transactionId,
            $request->order?->id,
            $request->eci,
            $request->cavv,
            $request->mpiTransactionId,
            $merchantId,
            $password,
            $terminalNo,
            $allowNonSecure,
        );

        $xml = self::open($fields);
        $xml .= '<CustomInstallments>';
        $xml .= '<MaturityPeriod>' . $request->maturityPeriod . '</MaturityPeriod>';
        $xml .= '<Frequency>' . $request->frequency . '</Frequency>';
        $xml .= '</CustomInstallments>';
        $xml .= '</VposRequest>';

        return $xml;
    }

    public static function flexSale(
        AgricultureFlexSaleRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): string {
        self::assertInstallments($request->installments, $request->amount);

        $fields = self::cardSaleFields(
            'TKFlexSale',
            $request->amount,
            $request->currency,
            $request->card,
            $request->clientIp,
            $request->transactionId,
            $request->order?->id,
            $request->eci,
            $request->cavv,
            $request->mpiTransactionId,
            $merchantId,
            $password,
            $terminalNo,
            $allowNonSecure,
        );
        $fields['NumberOfInstallments'] = (string) count($request->installments);

        $xml = self::open($fields);
        $xml .= self::customInstallments($request->installments);
        $xml .= '</VposRequest>';

        return $xml;
    }

    /**
     * @return array<string, string>
     */
    public static function cardQuery(string $type, AgricultureCardRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        if ($request->clientIp === null || $request->clientIp === '') {
            throw new AgricultureException("clientIp is required for Vakıfbank {$type}.");
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => $type,
            'TransactionId' => self::transactionId($request->transactionId),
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

        return $fields;
    }

    public static function flexRefund(
        AgricultureFlexRefundRequest $request,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): string {
        if (trim($request->referenceTransactionId) === '') {
            throw new AgricultureException('ReferenceTransactionId is required for Vakıfbank agriculture flex refund.');
        }

        if ($request->clientIp === null || $request->clientIp === '') {
            throw new AgricultureException('clientIp is required for Vakıfbank agriculture flex refund.');
        }

        self::assertInstallments($request->installments, $request->amount);

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Refund',
            'TransactionId' => self::transactionId($request->transactionId),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'ReferenceTransactionId' => $request->referenceTransactionId,
            'ClientIp' => $request->clientIp,
            'NumberOfInstallments' => (string) count($request->installments),
        ];

        $xml = self::open($fields);
        $xml .= self::customInstallments($request->installments);
        $xml .= '</VposRequest>';

        return $xml;
    }

    /**
     * @return array<string, string>
     */
    private static function cardSaleFields(
        string $type,
        int $amount,
        string $currency,
        Card $card,
        ?string $clientIp,
        ?string $transactionId,
        ?string $orderId,
        ?string $eci,
        ?string $cavv,
        ?string $mpiTransactionId,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure,
    ): array {
        $threeD = PaymentRequest::normalizeThreeD($eci, $cavv, $mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException("Vakıfbank non-secure {$type} is disabled. Complete 3D Secure or set allow_non_secure.");
        }

        if ($threeD === null) {
            PaymentRequest::assertNonSecureCard($card);
        }

        if ($clientIp === null || $clientIp === '') {
            throw new PaymentException('clientIp is required for Vakıfbank payments.');
        }

        $fields = [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => $type,
            'TransactionId' => self::transactionId($transactionId),
            'CurrencyAmount' => Currency::toDecimal($amount),
            'CurrencyCode' => VakifbankCurrency::numericCode($currency),
            'Pan' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'Expiry' => $card->expiryYyyyMm(),
            'ClientIp' => $clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($card->cvv !== null && $card->cvv !== '') {
            $fields['Cvv'] = $card->cvv;
        }

        if ($orderId !== null && $orderId !== '') {
            $fields['OrderId'] = $orderId;
        }

        if ($threeD !== null) {
            $fields['ECI'] = $threeD['eci'];
            $fields['CAVV'] = $threeD['cavv'];
            $fields['MpiTransactionId'] = $threeD['mpiTransactionId'];
        }

        return $fields;
    }

    /**
     * @param list<AgricultureInstallment> $installments
     */
    private static function assertInstallments(array $installments, int $amount): void
    {
        if ($installments === []) {
            throw new AgricultureException('Vakıfbank agriculture flex requires at least one installment.');
        }

        $sum = 0;
        foreach ($installments as $installment) {
            if (!$installment instanceof AgricultureInstallment) {
                throw new AgricultureException('Vakıfbank agriculture flex installments are invalid.');
            }
            if (preg_match('/^\d{8}$/', $installment->date) !== 1) {
                throw new AgricultureException('Vakıfbank agriculture installment date must be YYYYMMDD.');
            }
            if ($installment->amount <= 0) {
                throw new AgricultureException('Vakıfbank agriculture installment amount must be greater than zero.');
            }
            $sum += $installment->amount;
        }

        if ($sum !== $amount) {
            throw new AgricultureException('Vakıfbank agriculture flex installment amounts must equal the total.');
        }
    }

    /**
     * @param list<AgricultureInstallment> $installments
     */
    private static function customInstallments(array $installments): string
    {
        $xml = '<CustomInstallments>';
        foreach ($installments as $installment) {
            $xml .= '<CustomInstallment date="' . htmlspecialchars($installment->date, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                . '" amount="' . htmlspecialchars(Currency::toDecimal($installment->amount), ENT_XML1 | ENT_QUOTES, 'UTF-8')
                . '"/>';
        }
        $xml .= '</CustomInstallments>';

        return $xml;
    }

    /**
     * @param array<string, string> $fields
     */
    private static function open(array $fields): string
    {
        $xml = '<VposRequest>';
        foreach ($fields as $name => $value) {
            $xml .= '<' . $name . '>' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $name . '>';
        }

        return $xml;
    }

    private static function transactionId(?string $transactionId): string
    {
        return ($transactionId !== null && $transactionId !== '')
            ? $transactionId
            : bin2hex(random_bytes(16));
    }
}
