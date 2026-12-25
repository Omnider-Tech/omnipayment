<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;

interface SupportsPayTrServices
{
    public function createEftPaymentForm(PaymentFormRequest $request): PaymentFormResponse;

    public function createBkmForm(PaymentFormRequest $request): ThreeDFormResponse;

    public function createStoredCardThreeDForm(
        PaymentFormRequest $request,
        string $utoken,
        string $ctoken,
        ?string $cvv = null,
        int $installment = 1,
    ): ThreeDFormResponse;

    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function installmentRates(?string $requestId = null): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createLink(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function deleteLink(string $token): array;

    /**
     * @return array<string, mixed>
     */
    public function sendLinkSms(string $id, string $cellPhone): array;

    /**
     * @return array<string, mixed>
     */
    public function sendLinkEmail(string $id, string $email): array;

    public function verifyLinkCallback(PaymentFormVerifyRequest $request): PaymentResponse;

    /**
     * @return array<string, mixed>
     */
    public function transactionHistory(string $startDate, string $endDate): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function platformTransfer(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function returnedTransfers(string $startDate, string $endDate, bool $dummy = false): array;

    /**
     * @param list<array<string, mixed>>|string $transInfo
     * @return array<string, mixed>
     */
    public function sendReturnedFromAccount(string $transId, array|string $transInfo): array;
}
