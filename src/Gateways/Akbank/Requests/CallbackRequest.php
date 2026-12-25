<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Akbank\AkbankCurrency;
use OmniPayment\Gateways\Akbank\Support\AkbankJson;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\AkbankHash;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $responseCode,
        public readonly ?string $responseMessage,
        public readonly ?string $hostResponseCode,
        public readonly ?string $hostMessage,
        public readonly string $orderId,
        public readonly ?string $amount,
        public readonly ?string $merchantSafeId,
        public readonly ?string $terminalSafeId,
        public readonly ?string $rrn,
        public readonly ?string $authCode,
        public readonly int $installment,
        public readonly ?string $mdStatus,
        public readonly ?string $maskedCardNumber,
        public readonly string $hash,
        public readonly string $hashParams,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for Akbank payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Akbank payment form verification.');
        }

        if (AkbankCurrency::tryFromRequest($request->currency) === null) {
            throw new VerificationException("Akbank currency [{$request->currency}] is not supported.");
        }

        $payload = $request->payload;
        $orderId = AkbankJson::pick($payload, 'orderId') ?? '';
        $hash = AkbankJson::pick($payload, 'hash') ?? '';
        $hashParams = AkbankJson::pick($payload, 'hashParams') ?? '';

        return new self(
            responseCode: AkbankJson::pick($payload, 'responseCode') ?? '',
            responseMessage: AkbankJson::pick($payload, 'responseMessage'),
            hostResponseCode: AkbankJson::pick($payload, 'hostResponseCode'),
            hostMessage: AkbankJson::pick($payload, 'hostMessage'),
            orderId: $orderId,
            amount: AkbankJson::pick($payload, 'amount'),
            merchantSafeId: AkbankJson::pick($payload, 'merchantSafeId'),
            terminalSafeId: AkbankJson::pick($payload, 'terminalSafeId'),
            rrn: self::rrn(AkbankJson::pick($payload, 'rrn')),
            authCode: AkbankJson::pick($payload, 'authCode'),
            installment: max(1, (int) (AkbankJson::pick($payload, 'installCount') ?? '1')),
            mdStatus: AkbankJson::pick($payload, 'mdStatus'),
            maskedCardNumber: AkbankJson::pick($payload, 'maskedCardNumber'),
            hash: $hash,
            hashParams: $hashParams,
            raw: $payload,
        );
    }

    public function assertVerified(
        string $secretKey,
        string $merchantSafeId,
        string $terminalSafeId,
        string $expectedOrderId,
        int $expectedAmount,
        AkbankHash $hash,
    ): void {
        $params = array_values(array_filter(
            explode('+', $hash->normalizeHashParams($this->hashParams)),
            static fn (string $part): bool => $part !== '',
        ));

        if ($this->hash === '' || $params === []) {
            throw new VerificationException('Akbank callback signature fields are missing.', $this->raw);
        }

        foreach (['responseCode', 'orderId'] as $required) {
            if (!$this->hashParamsHas($params, $required)) {
                throw new VerificationException('Akbank callback hashParams must include responseCode and orderId.', $this->raw);
            }
        }

        $values = '';
        foreach ($params as $param) {
            $values .= (string) (AkbankJson::pick($this->raw, $param) ?? '');
        }

        if (!$hash->verify($values, $this->hash, $secretKey)) {
            throw new VerificationException('Akbank callback signature verification failed.', $this->raw);
        }

        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('Akbank callback orderId does not match.', $this->raw);
        }

        if ($this->merchantSafeId !== null && $this->merchantSafeId !== '' && !hash_equals($merchantSafeId, $this->merchantSafeId)) {
            throw new VerificationException('Akbank callback merchantSafeId does not match.', $this->raw);
        }

        if ($this->terminalSafeId !== null && $this->terminalSafeId !== '' && !hash_equals($terminalSafeId, $this->terminalSafeId)) {
            throw new VerificationException('Akbank callback terminalSafeId does not match.', $this->raw);
        }

        if ($this->amount !== null && $this->amount !== '') {
            $callbackAmount = Currency::toMinor($this->amount);
            if ($callbackAmount !== $expectedAmount) {
                throw new VerificationException('Akbank callback amount does not match.', $this->raw);
            }
        }
    }

    public function isApproved(): bool
    {
        if ($this->responseCode !== AkbankJson::SUCCESS) {
            return false;
        }

        $host = $this->hostResponseCode ?? '';

        return $host === '' || $host === '00';
    }

    public function resultDetail(): ?string
    {
        $message = $this->hostMessage ?: $this->responseMessage;
        if ($message === null || $message === '') {
            return null;
        }

        $clean = preg_replace('/^VPS-\d+\s*-\s*/', '', $message);

        return is_string($clean) && $clean !== '' ? $clean : $message;
    }

    /**
     * @param list<string> $params
     */
    private function hashParamsHas(array $params, string $required): bool
    {
        foreach ($params as $param) {
            if (strcasecmp($param, $required) === 0) {
                return true;
            }
        }

        return false;
    }

    private static function rrn(?string $rrn): ?string
    {
        if ($rrn === null || $rrn === '' || $rrn === '0') {
            return null;
        }

        return $rrn;
    }
}
