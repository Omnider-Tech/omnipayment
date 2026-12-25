<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayFor\PayForCurrency;
use OmniPayment\Gateways\PayFor\Support\PayForXml;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\PayForHash;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $procReturnCode,
        public readonly ?string $errorMessage,
        public readonly string $orderId,
        public readonly ?string $amount,
        public readonly ?string $merchantId,
        public readonly ?string $transactionId,
        public readonly ?string $authCode,
        public readonly ?string $hostRefNum,
        public readonly int $installment,
        public readonly ?string $threeDStatus,
        public readonly ?string $maskedPan,
        public readonly ?string $txnType,
        public readonly ?string $secureType,
        public readonly ?string $requestGuid,
        public readonly string $responseRnd,
        public readonly string $hash,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for PayFor payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for PayFor payment form verification.');
        }

        if (PayForCurrency::tryFromRequest($request->currency) === null) {
            throw new VerificationException("PayFor currency [{$request->currency}] is not supported.");
        }

        $payload = $request->payload;
        $installment = PayForXml::pick($payload, 'InstallmentCount') ?? '0';

        return new self(
            procReturnCode: PayForXml::pick($payload, 'ProcReturnCode') ?? '',
            errorMessage: PayForXml::stringOrNull(PayForXml::pick($payload, 'ErrMsg'))
                ?? PayForXml::stringOrNull(PayForXml::pick($payload, 'IrcDet')),
            orderId: PayForXml::pick($payload, 'OrderId') ?? '',
            amount: PayForXml::pick($payload, 'PurchAmount'),
            merchantId: PayForXml::pick($payload, 'MerchantID') ?? PayForXml::pick($payload, 'MerchantId'),
            transactionId: PayForXml::stringOrNull(PayForXml::pick($payload, 'TransId'))
                ?? PayForXml::stringOrNull(PayForXml::pick($payload, 'HostRefNum')),
            authCode: PayForXml::stringOrNull(PayForXml::pick($payload, 'AuthCode')),
            hostRefNum: PayForXml::stringOrNull(PayForXml::pick($payload, 'HostRefNum')),
            installment: max(1, (int) $installment),
            threeDStatus: PayForXml::stringOrNull(PayForXml::pick($payload, '3DStatus')),
            maskedPan: PayForXml::stringOrNull(PayForXml::pick($payload, 'CardMask')),
            txnType: PayForXml::stringOrNull(PayForXml::pick($payload, 'TxnType')),
            secureType: PayForXml::stringOrNull(PayForXml::pick($payload, 'SecureType')),
            requestGuid: PayForXml::stringOrNull(PayForXml::pick($payload, 'RequestGuid')),
            responseRnd: PayForXml::pick($payload, 'ResponseRnd') ?? '',
            hash: PayForXml::pick($payload, 'ResponseHash') ?? '',
            raw: $payload,
        );
    }

    public function assertVerified(
        string $merchantPass,
        string $merchantId,
        string $userCode,
        string $expectedOrderId,
        int $expectedAmount,
        PayForHash $hash,
    ): void {
        $expected = $hash->generateCallback(
            $merchantId,
            $merchantPass,
            $this->orderId,
            (string) ($this->authCode ?? ''),
            $this->procReturnCode,
            (string) ($this->threeDStatus ?? ''),
            $this->responseRnd,
            $userCode,
        );

        if (!$hash->verify($this->hash, $expected)) {
            throw new VerificationException('PayFor callback signature verification failed.', $this->raw);
        }

        if ($this->merchantId !== null && $this->merchantId !== '' && !hash_equals($merchantId, $this->merchantId)) {
            throw new VerificationException('PayFor callback merchantId does not match.', $this->raw);
        }

        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('PayFor callback OrderId does not match.', $this->raw);
        }

        if ($this->amount !== null && $this->amount !== '') {
            if (Currency::toMinor($this->amount) !== $expectedAmount) {
                throw new VerificationException('PayFor callback amount does not match.', $this->raw);
            }
        }
    }

    public function isApproved(): bool
    {
        return $this->procReturnCode === '00' && $this->threeDStatus === '1';
    }

    public function isThreeDAuthenticated(): bool
    {
        return $this->threeDStatus === '1';
    }

    public function isClassicThreeD(): bool
    {
        $secureType = strtolower((string) $this->secureType);
        if (in_array($secureType, ['3dpay', '3dhost'], true)) {
            return false;
        }
        if ($secureType === '3dmodel') {
            return true;
        }

        return $this->requestGuid !== null && ($this->procReturnCode !== '00' || $this->authCode === null);
    }

    public function isPreAuth(): bool
    {
        return strcasecmp((string) $this->txnType, 'PreAuth') === 0;
    }
}
