<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Hash\MultinetHash;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $hasError,
        public readonly string $resultCode,
        public readonly ?string $resultMessage,
        public readonly string $transferServerRefNo,
        public readonly string $responseSign,
        public readonly string $requestId,
        public readonly ?string $storedRequestId,
        public readonly ?string $sourceAccountNumberToDisplay,
        public readonly ?string $issuerProductId,
        public readonly mixed $isFiscal,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for Multinet payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Multinet payment form verification.');
        }

        if (strtoupper($request->currency) !== 'TRY') {
            throw new VerificationException('Multinet payments support TRY only.');
        }

        $payload = self::normalize($request->payload);
        $hasError = self::hasError($payload['haserror'] ?? null);
        $resultCode = MultinetJson::stringOrNull($payload['resultcode'] ?? null) ?? '';
        $transferServerRefNo = MultinetJson::stringOrNull($payload['transferserverrefno'] ?? null) ?? '';
        $responseSign = MultinetJson::stringOrNull($payload['responsesign'] ?? null) ?? '';
        $requestId = MultinetJson::stringOrNull($payload['requestid'] ?? null) ?? '';
        $storedRequestId = MultinetJson::stringOrNull($request->requestId)
            ?? MultinetJson::stringOrNull($payload['storedrequestid'] ?? $payload['expectedrequestid'] ?? null);

        return new self(
            hasError: $hasError,
            resultCode: $resultCode,
            resultMessage: MultinetJson::stringOrNull($payload['resultmessage'] ?? null),
            transferServerRefNo: $transferServerRefNo,
            responseSign: $responseSign,
            requestId: $requestId,
            storedRequestId: $storedRequestId,
            sourceAccountNumberToDisplay: MultinetJson::stringOrNull(
                $payload['sourceaccountnumbertodisplay'] ?? $payload['sourceaccounttodisplay'] ?? null,
            ),
            issuerProductId: MultinetJson::stringOrNull($payload['issuerproductid'] ?? null),
            isFiscal: $payload['isfiscal'] ?? null,
            raw: $request->payload,
        );
    }

    public function assertApproved(string $saltKey, MultinetHash $hash): void
    {
        if ($this->hasError) {
            throw new VerificationException(
                $this->resultMessage ?: 'Multinet payment form callback reported an error.',
                $this->raw,
            );
        }

        if ($this->resultCode !== '0') {
            throw new VerificationException(
                $this->resultMessage ?: 'Multinet payment form callback was not approved.',
                $this->raw,
            );
        }

        if ($this->transferServerRefNo === '' || $this->responseSign === '' || $this->requestId === '') {
            throw new VerificationException('Multinet callback signature fields are missing.', $this->raw);
        }

        if ($this->storedRequestId === null || $this->storedRequestId === '') {
            throw new VerificationException('requestId is required for Multinet payment form verification.', $this->raw);
        }

        if (!hash_equals($this->storedRequestId, $this->requestId)) {
            throw new VerificationException('Multinet callback requestId does not match.', $this->raw);
        }

        $expected = $hash->generateFrom([$saltKey, $this->transferServerRefNo, $this->requestId]);
        $actual = $hash->normalizeResponseSign($this->responseSign);
        if (!hash_equals($expected, $actual)) {
            throw new VerificationException('Multinet callback signature verification failed.', $this->raw);
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function normalize(array $payload): array
    {
        $normalized = [];
        foreach ($payload as $key => $value) {
            $normalized[strtolower((string) $key)] = $value;
        }

        return $normalized;
    }

    private static function hasError(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (is_bool($value)) {
            return $value;
        }

        $text = strtolower(trim((string) $value));

        return !in_array($text, ['0', 'false', 'no'], true);
    }
}
