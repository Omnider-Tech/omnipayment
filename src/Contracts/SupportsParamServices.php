<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;

interface SupportsParamServices
{
    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function installmentRates(?string $requestId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function companyRates(): array;

    /**
     * @param array<string, mixed> $rates
     * @return array<string, mixed>
     */
    public function updateSpecialRates(string $rateId, array $rates): array;

    public function payLegacy(PaymentRequest $request): PaymentResponse;

    public function payPosOdeme(PaymentRequest $request): PaymentResponse;

    public function payWns(PaymentRequest $request): PaymentResponse;

    /**
     * @return array<string, mixed>
     */
    public function queryByReceipt(string $dekontId, ?string $orderId = null, ?string $islemId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function cancelByReceipt(string $dekontId, string $status = 'IPTAL'): array;

    /**
     * @return array<string, mixed>
     */
    public function refundByReceipt(string $dekontId, int $amount, string $status = 'IADE'): array;

    /**
     * @return array<string, mixed>
     */
    public function transactionHistory(string $startDate, string $endDate, ?string $type = null, ?string $status = null): array;

    /**
     * @return array<string, mixed>
     */
    public function sendReceipt(string $dekontId, string $email): array;

    /**
     * @return array<string, mixed>
     */
    public function etsKontrol(string $kisiTc): array;

    public function createSharedPaymentForm(PaymentFormRequest $request): PaymentFormResponse;

    /**
     * @return array<string, mixed>
     */
    public function sharedPaymentList(string $startDate, string $endDate, ?string $terminalId = null, ?string $kisiTc = null): array;

    /**
     * @return array<string, mixed>
     */
    public function sendHostReceipt(string $dekontId, string $email, ?string $clientIp = null): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionPreview(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionSave(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionList(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionDetail(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionActivate(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionDeactivate(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function encryptInstructionCard(string $cardNumber, string $merchantUid): array;
}
