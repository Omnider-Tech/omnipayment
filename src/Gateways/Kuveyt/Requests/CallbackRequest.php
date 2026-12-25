<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Support\Hash\KuveytHash;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $responseCode,
        public readonly ?string $responseMessage,
        public readonly string $orderId,
        public readonly string $remoteOrderId,
        public readonly ?string $md,
        public readonly ?string $hash,
        public readonly ?string $amount,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(VerifyRequest $request): self
    {
        $payload = $request->payload;
        $encoded = KuveytXml::pick($payload, 'AuthenticationResponse');
        $raw = $payload;
        if ($encoded !== null && $encoded !== '') {
            $decoded = KuveytXml::decode($encoded);
            if ($decoded === null) {
                throw new VerificationException('Kuveyt AuthenticationResponse is unreadable.', $payload);
            }
            $raw = $decoded;
        } elseif (isset($payload['VPosMessage']) || isset($payload['ResponseCode'])) {
            $raw = $payload;
        } else {
            throw new VerificationException('Kuveyt callback AuthenticationResponse is missing.', $payload);
        }

        $vpos = is_array($raw['VPosMessage'] ?? null) ? $raw['VPosMessage'] : [];

        return new self(
            responseCode: KuveytXml::stringOrNull($raw['ResponseCode'] ?? null) ?? '',
            responseMessage: KuveytXml::stringOrNull($raw['ResponseMessage'] ?? null),
            orderId: KuveytXml::stringOrNull($raw['MerchantOrderId'] ?? null)
                ?? KuveytXml::stringOrNull($vpos['MerchantOrderId'] ?? null)
                ?? '',
            remoteOrderId: KuveytXml::stringOrNull($raw['OrderId'] ?? null) ?? '',
            md: KuveytXml::stringOrNull($raw['MD'] ?? null),
            hash: KuveytXml::stringOrNull($raw['HashData'] ?? null),
            amount: KuveytXml::stringOrNull($vpos['Amount'] ?? $raw['Amount'] ?? null),
            raw: $raw,
        );
    }

    public function assertVerified(string $password, int $expectedAmount, KuveytHash $hash): void
    {
        if ($this->hash !== null && $this->hash !== '') {
            $expected = $hash->generateCallback($this->orderId, $this->responseCode, $this->remoteOrderId, $password);
            if (!$hash->verify($this->hash, $expected)) {
                throw new VerificationException('Kuveyt callback signature verification failed.', $this->raw);
            }
        }

        if ($this->amount !== null && $this->amount !== '' && KuveytXml::amountToMinor($this->amount) !== $expectedAmount) {
            throw new VerificationException('Kuveyt callback amount does not match.', $this->raw);
        }
    }

    public function isApproved(): bool
    {
        return $this->responseCode === '00';
    }
}
