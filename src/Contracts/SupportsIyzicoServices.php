<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Card;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;

interface SupportsIyzicoServices
{
    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array;

    public function createPayWithIyzicoForm(PaymentFormRequest $request): PaymentFormResponse;

    /**
     * @return array<string, mixed>
     */
    public function initializeBkm(PaymentFormRequest $request): array;

    /**
     * @return array<string, mixed>
     */
    public function retrieveBkm(string $token, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function addBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function retrieveBlacklistedCard(string $cardNumber, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function removeBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function inquireLoyalty(Card $card, string $currency = 'TRY', ?string $conversationId = null): array;

    public function createThreeDPreAuthForm(ThreeDFormRequest $request): ThreeDFormResponse;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createSubMerchant(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateSubMerchant(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function retrieveSubMerchant(string $subMerchantExternalId): array;

    /**
     * @return array<string, mixed>
     */
    public function approveItem(string $paymentTransactionId): array;

    /**
     * @return array<string, mixed>
     */
    public function disapproveItem(string $paymentTransactionId): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updatePaymentItem(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createLink(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createFastLink(array $payload): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateLink(string $token, array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function updateLinkStatus(string $token, string $status): array;

    /**
     * @return array<string, mixed>
     */
    public function searchLinks(int $page = 1, int $count = 10): array;

    /**
     * @return array<string, mixed>
     */
    public function retrieveLink(string $token): array;

    /**
     * @return array<string, mixed>
     */
    public function deleteLink(string $token): array;

    /**
     * @return array<string, mixed>
     */
    public function reportingScroll(?string $transactionDate = null, ?string $conversationId = null): array;

    /**
     * @return array<string, mixed>
     */
    public function reportingTransactions(string $transactionDate, int $page = 1): array;

    /**
     * @return array<string, mixed>
     */
    public function reportingPayment(string $paymentId): array;

    /**
     * @return array<string, mixed>
     */
    public function payoutCompleted(string $date): array;

    /**
     * @return array<string, mixed>
     */
    public function bouncedPayments(string $date): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function subscriptionRequest(string $method, string $path, ?array $payload = null): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function payPos(string $operation, array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array;
}
