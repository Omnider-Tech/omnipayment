<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $response,
        public readonly string $orderId,
        public readonly string $transactionId,
        public readonly string $transactionDate,
        public readonly string $hash,
        public readonly ?string $errorCode,
        public readonly ?string $errorMessage,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        $payload = self::normalize($request->payload);
        $response = self::string($payload['response'] ?? '');
        $orderId = self::string($payload['orderid'] ?? '');
        $transactionId = self::string($payload['transactionid'] ?? '');
        $transactionDate = self::string($payload['transactiondate'] ?? '');
        $hash = self::string($payload['hash'] ?? '');

        if ($orderId === '') {
            throw new VerificationException('Setcard callback orderid is missing.', $request->payload);
        }

        if (trim($request->orderId) === '' || !hash_equals(trim($request->orderId), $orderId)) {
            throw new VerificationException('Setcard callback orderid does not match.', $request->payload);
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Setcard payment form verification.');
        }

        if (strtoupper($request->currency) !== 'TRY') {
            throw new VerificationException('Setcard payments support TRY only.');
        }

        return new self(
            response: $response,
            orderId: $orderId,
            transactionId: $transactionId,
            transactionDate: $transactionDate,
            hash: $hash,
            errorCode: self::nullable($payload['errorcode'] ?? null),
            errorMessage: self::nullable($payload['errormessage'] ?? null),
            raw: $request->payload,
        );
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

    private static function string(mixed $value): string
    {
        if ($value === null || is_array($value)) {
            return '';
        }

        return trim((string) $value);
    }

    private static function nullable(mixed $value): ?string
    {
        $text = self::string($value);

        return $text === '' ? null : $text;
    }
}
