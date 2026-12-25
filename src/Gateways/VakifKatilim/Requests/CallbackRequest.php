<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\VerifyRequest;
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

        return self::fromPayload($request->payload, trim($request->orderId), $request->amount);
    }

    public static function fromThreeDVerifyRequest(VerifyRequest $request): self
    {
        if (trim($request->verifyEnrollmentRequestId) === '') {
            throw new VerificationException('verifyEnrollmentRequestId is required for Vakıf Katılım 3D verification.');
        }
        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Vakıf Katılım 3D verification.');
        }

        return self::fromPayload($request->payload, trim($request->verifyEnrollmentRequestId), $request->amount);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload, string $expectedOrderId, int $amount): self
    {
        if ($expectedOrderId === '') {
            throw new VerificationException('orderId is required for Vakıf Katılım verification.');
        }
        if ($amount <= 0) {
            throw new VerificationException('amount is required for Vakıf Katılım verification.');
        }

        $raw = self::normalizePayload($payload);

        return new self(
            responseCode: VakifKatilimXml::pick($raw, 'ResponseCode') ?? '',
            responseMessage: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'ResponseMessage')),
            orderId: VakifKatilimXml::pick($raw, 'MerchantOrderId') ?? '',
            remoteOrderId: VakifKatilimXml::pick($raw, 'OrderId') ?? '',
            md: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'MD')),
            hash: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'HashData')),
            authCode: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'ProvisionNumber')),
            rrn: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'RRN')),
            stan: VakifKatilimXml::stringOrNull(VakifKatilimXml::pick($raw, 'Stan')),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private static function normalizePayload(array $payload): array
    {
        foreach (['AuthenticationResponse', 'ResponseMessage'] as $key) {
            $encoded = VakifKatilimXml::pick($payload, $key);
            if ($encoded === null) {
                continue;
            }
            $decodedText = html_entity_decode(urldecode($encoded), ENT_QUOTES | ENT_XML1, 'UTF-8');
            if (!str_starts_with(ltrim($decodedText), '<')) {
                continue;
            }
            $decoded = VakifKatilimXml::decode($decodedText);
            if ($decoded === null) {
                throw new VerificationException('Vakıf Katılım callback XML is unreadable.', $payload);
            }

            return $decoded + $payload;
        }

        return $payload;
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
