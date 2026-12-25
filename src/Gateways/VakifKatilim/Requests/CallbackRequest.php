<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Hash\VakifKatilimHash;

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
        public readonly ?string $authCode,
        public readonly ?string $rrn,
        public readonly ?string $stan,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for Vakıf Katılım payment form verification.');
        }
        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Vakıf Katılım payment form verification.');
        }

        $payload = $request->payload;

        return new self(
            responseCode: VakifKatilimXml::pick($payload, 'ResponseCode') ?? '',
            responseMessage: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'ResponseMessage')),
            orderId: VakifKatilimXml::pick($payload, 'MerchantOrderId') ?? '',
            remoteOrderId: VakifKatilimXml::pick($payload, 'OrderId') ?? '',
            md: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'MD')),
            hash: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'HashData')),
            authCode: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'ProvisionNumber')),
            rrn: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'RRN')),
            stan: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($payload, 'Stan')),
            raw: $payload,
        );
    }

    public function assertVerified(
        string $password,
        string $expectedOrderId,
        VakifKatilimHash $hash,
    ): void {
        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('Vakıf Katılım callback MerchantOrderId does not match.', $this->raw);
        }

        if ($this->hash !== null && $this->hash !== '' && $this->responseCode === '00') {
            $expected = $hash->generateCallback($this->orderId, $this->responseCode, $this->remoteOrderId, $password);
            if (!$hash->verify($this->hash, $expected)) {
                throw new VerificationException('Vakıf Katılım callback signature verification failed.', $this->raw);
            }
        }
    }

    public function isApproved(): bool
    {
        return $this->responseCode === '00';
    }

    public function needsProvision(): bool
    {
        return $this->isApproved() && $this->md !== null && ($this->authCode === null || $this->authCode === '');
    }
}
