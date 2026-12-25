<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest as RecurringRequestModel;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Gateways\Vakifbank\VakifbankCurrency;
use OmniPayment\Support\Currency;

final class RecurringRequest
{
    /** @var list<string> */
    private const FREQUENCY_TYPES = ['Day', 'Month', 'Year'];

    /**
     * @return array<string, string>
     */
    public static function sale(
        RecurringRequestModel $request,
        string $merchantId,
        string $password,
        string $terminalNo,
        bool $allowNonSecure = false,
    ): array {
        if (!in_array($request->frequencyType, self::FREQUENCY_TYPES, true)) {
            throw new RecurringException('Vakıfbank recurring FrequencyType must be Day, Month or Year.');
        }

        if ($request->frequency < 1 || $request->installmentCount < 1) {
            throw new RecurringException('Vakıfbank recurring Frequency and InstallmentCount must be at least 1.');
        }

        if (preg_match('/^\d{8}$/', $request->triggerDate) !== 1) {
            throw new RecurringException('Vakıfbank recurring TriggerDate must be YYYYMMDD.');
        }

        if ($request->order?->id === null || trim($request->order->id) === '') {
            throw new RecurringException('OrderId is required for Vakıfbank recurring; it is the instruction id.');
        }

        $threeD = PaymentRequest::normalizeThreeD($request->eci, $request->cavv, $request->mpiTransactionId);
        if ($threeD === null && !$allowNonSecure) {
            throw new PaymentException('Vakıfbank non-secure recurring is disabled. Complete 3D Secure or set allow_non_secure.');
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
            'TransactionType' => 'Sale',
            'TransactionId' => ($request->transactionId !== null && $request->transactionId !== '')
                ? $request->transactionId
                : bin2hex(random_bytes(16)),
            'CurrencyAmount' => Currency::toDecimal($request->amount),
            'CurrencyCode' => VakifbankCurrency::numericCode($request->currency),
            'Pan' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'Expiry' => $request->card->expiryYyyyMm(),
            'IsRecurring' => 'true',
            'RecurringFrequencyType' => $request->frequencyType,
            'RecurringFrequency' => (string) $request->frequency,
            'TriggerDate' => $request->triggerDate,
            'RecurringInstallmentCount' => (string) $request->installmentCount,
            'ClientIp' => $request->clientIp,
            'TransactionDeviceSource' => '0',
        ];

        if ($request->endDate !== null && $request->endDate !== '') {
            if (preg_match('/^\d{8}$/', $request->endDate) !== 1) {
                throw new RecurringException('Vakıfbank recurring RecurringEndDate must be YYYYMMDD.');
            }
            $fields['RecurringEndDate'] = $request->endDate;
        }

        if ($request->card->cvv !== null && $request->card->cvv !== '') {
            $fields['Cvv'] = $request->card->cvv;
        }

        if ($request->order?->id) {
            $fields['OrderId'] = $request->order->id;
        }

        if ($request->customerNumber !== null && $request->customerNumber !== '') {
            $fields['CustomerNumber'] = $request->customerNumber;
        }

        if ($request->customerName !== null && $request->customerName !== '') {
            $fields['CustomerName'] = $request->customerName;
        }

        if ($threeD !== null) {
            $fields['ECI'] = $threeD['eci'];
            $fields['CAVV'] = $threeD['cavv'];
            $fields['MpiTransactionId'] = $threeD['mpiTransactionId'];
        }

        return $fields;
    }

    public static function query(RecurringQueryRequest $request, string $merchantId, string $password): string
    {
        if (trim($request->batchOrderId) === '') {
            throw new RecurringException('BatchOrderId is required for Vakıfbank recurring query.');
        }

        $now = (new \DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');

        return '<BatchTransactionSumDetailRequest>'
            . '<RequestInfo>'
            . '<ClientId>' . self::escape($merchantId) . '</ClientId>'
            . '<ClientPassword>' . self::escape($password) . '</ClientPassword>'
            . '<ClientRequestDateTime>' . $now . '</ClientRequestDateTime>'
            . '<ClientRequestId>' . bin2hex(random_bytes(8)) . '</ClientRequestId>'
            . '</RequestInfo>'
            . '<MerchantCriteria>'
            . '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>'
            . '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>'
            . '</MerchantCriteria>'
            . '<BatchOrderId>' . self::escape($request->batchOrderId) . '</BatchOrderId>'
            . '</BatchTransactionSumDetailRequest>';
    }

    public static function update(RecurringUpdateRequest $request, string $merchantId, string $password): string
    {
        if (trim($request->batchOrderId) === '') {
            throw new RecurringException('BatchOrderId is required for Vakıfbank recurring update.');
        }

        $hasNewPan = $request->newPan !== null && $request->newPan !== '';
        if ($hasNewPan && ($request->newExpiry === null || preg_match('/^\d{6}$/', $request->newExpiry) !== 1)) {
            throw new RecurringException('Vakıfbank recurring card update requires NewExpiryInformation as YYYYMM.');
        }

        $xml = '<EditMerchantBatchTransactionSumRequest>';
        $xml .= '<MerchantCriteriaInfo>';
        $xml .= '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>';
        $xml .= '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>';
        $xml .= '</MerchantCriteriaInfo>';
        $xml .= '<BatchOrderId>' . self::escape($request->batchOrderId) . '</BatchOrderId>';
        $xml .= '<HasNewPanInformation>' . ($hasNewPan ? 'true' : 'false') . '</HasNewPanInformation>';

        if ($hasNewPan) {
            $xml .= '<NewPanInformation>' . self::escape(preg_replace('/\D+/', '', $request->newPan) ?? $request->newPan) . '</NewPanInformation>';
            $xml .= '<NewExpiryInformation>' . self::escape((string) $request->newExpiry) . '</NewExpiryInformation>';
        } elseif ($request->newExpiry !== null && $request->newExpiry !== '') {
            $xml .= '<NewExpiryInformation>' . self::escape($request->newExpiry) . '</NewExpiryInformation>';
        }

        if ($request->status !== null && $request->status !== '') {
            $xml .= '<TransactionSumStatus>' . self::escape($request->status) . '</TransactionSumStatus>';
        }

        if ($request->newProcessTime !== null && $request->newProcessTime !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->newProcessTime) !== 1) {
                throw new RecurringException('Vakıfbank recurring NewProcessTime must be YYYY-MM-DD.');
            }
            $xml .= '<NewProcessTime>' . self::escape($request->newProcessTime) . '</NewProcessTime>';
        }

        if ($request->installmentCount !== null) {
            $xml .= '<InstallmentCount>' . $request->installmentCount . '</InstallmentCount>';
        }

        if ($request->orderDescription !== null && $request->orderDescription !== '') {
            $xml .= '<OrderDescription>' . self::escape($request->orderDescription) . '</OrderDescription>';
        }

        $xml .= '</EditMerchantBatchTransactionSumRequest>';

        return $xml;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
