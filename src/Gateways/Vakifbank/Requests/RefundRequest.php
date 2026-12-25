<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\RefundRequest as RefundRequestModel;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class RefundRequest
{
    /**
     * @return array<string, string>
     */
    public static function refund(RefundRequestModel $request, string $merchantId, string $password, string $terminalNo): array
    {
        if ($request->amount === null || $request->amount <= 0) {
            throw new RefundException('Refund amount is required for Vakıfbank.');
        }

        return self::refundFields(
            $request->referenceTransactionId,
            $request->amount,
            $request->clientIp,
            $request->transactionId,
            $merchantId,
            $password,
            $terminalNo,
        );
    }

    /**
     * @return array<string, string>
     */
    public static function partialRefund(PartialRefundRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        if ($request->amount <= 0) {
            throw new RefundException('Partial refund amount must be greater than zero.');
        }

        return self::refundFields(
            $request->referenceTransactionId,
            $request->amount,
            $request->clientIp,
            $request->transactionId,
            $merchantId,
            $password,
            $terminalNo,
        );
    }

    /**
     * @return array<string, string>
     */
    public static function cancel(CancelRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        self::assertReference($request->referenceTransactionId, CancelException::class);
        self::assertClientIp($request->clientIp, CancelException::class);

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Cancel',
            'TransactionId' => self::transactionId($request->transactionId),
            'ReferenceTransactionId' => $request->referenceTransactionId,
            'ClientIp' => (string) $request->clientIp,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function reversal(ReversalRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        if (trim($request->referenceTransactionId) === '') {
            throw new ReversalException('ReferenceTransactionId is required for Vakıfbank reversal.');
        }

        if ($request->clientIp === null || $request->clientIp === '') {
            throw new ReversalException('clientIp is required for Vakıfbank reversal.');
        }

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Reversal',
            'TransactionId' => self::transactionId($request->transactionId),
            'ReferenceTransactionId' => $request->referenceTransactionId,
            'ClientIp' => $request->clientIp,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function capture(CaptureRequest $request, string $merchantId, string $password, string $terminalNo): array
    {
        if (trim($request->referenceTransactionId) === '') {
            throw new CaptureException('ReferenceTransactionId is required for Vakıfbank capture.');
        }

        if ($request->amount <= 0) {
            throw new CaptureException('Capture amount must be greater than zero.');
        }

        if ($request->clientIp === null || $request->clientIp === '') {
            throw new CaptureException('clientIp is required for Vakıfbank capture.');
        }

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Capture',
            'TransactionId' => self::transactionId($request->transactionId),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'CurrencyCode' => VakifbankCurrency::numericCode($request->currency),
            'ReferenceTransactionId' => $request->referenceTransactionId,
            'ClientIp' => $request->clientIp,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function refundFields(
        string $referenceTransactionId,
        int $amount,
        ?string $clientIp,
        ?string $transactionId,
        string $merchantId,
        string $password,
        string $terminalNo,
    ): array {
        self::assertReference($referenceTransactionId, RefundException::class);
        self::assertClientIp($clientIp, RefundException::class);

        return [
            'MerchantId' => $merchantId,
            'Password' => $password,
            'TerminalNo' => $terminalNo,
            'TransactionType' => 'Refund',
            'TransactionId' => self::transactionId($transactionId),
            'CurrencyAmount' => Currency::toDecimal($amount),
            'ReferenceTransactionId' => $referenceTransactionId,
            'ClientIp' => (string) $clientIp,
        ];
    }

    /**
     * @param class-string<CancelException|RefundException> $exception
     */
    private static function assertReference(string $referenceTransactionId, string $exception): void
    {
        if (trim($referenceTransactionId) === '') {
            throw new $exception('ReferenceTransactionId is required for Vakıfbank.');
        }
    }

    /**
     * @param class-string<CancelException|RefundException> $exception
     */
    private static function assertClientIp(?string $clientIp, string $exception): void
    {
        if ($clientIp === null || $clientIp === '') {
            throw new $exception('clientIp is required for Vakıfbank cancel and refund.');
        }
    }

    private static function transactionId(?string $transactionId): string
    {
        return ($transactionId !== null && $transactionId !== '')
            ? $transactionId
            : bin2hex(random_bytes(16));
    }
}
