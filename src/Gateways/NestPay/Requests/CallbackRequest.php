<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\NestPay\NestPayCurrency;
use OmniPayment\Gateways\NestPay\Support\NestPayXml;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\NestPayHash;

final class CallbackRequest
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $response,
        public readonly string $procReturnCode,
        public readonly ?string $errorMessage,
        public readonly string $orderId,
        public readonly ?string $amount,
        public readonly ?string $clientId,
        public readonly ?string $transactionId,
        public readonly ?string $authCode,
        public readonly ?string $hostRefNum,
        public readonly int $installment,
        public readonly ?string $mdStatus,
        public readonly ?string $maskedPan,
        public readonly ?string $tranType,
        public readonly string $hash,
        public readonly array $raw,
        public readonly ?string $md = null,
        public readonly ?string $xid = null,
        public readonly ?string $eci = null,
        public readonly ?string $cavv = null,
        public readonly ?string $storeType = null,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for NestPay payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for NestPay payment form verification.');
        }

        if (NestPayCurrency::tryFromRequest($request->currency) === null) {
            throw new VerificationException("NestPay currency [{$request->currency}] is not supported.");
        }

        return self::fromPayload($request->payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): self
    {
        $installment = NestPayXml::pick($payload, 'Instalment')
            ?? NestPayXml::pick($payload, 'taksit')
            ?? '1';

        return new self(
            response: NestPayXml::pick($payload, 'Response') ?? '',
            procReturnCode: NestPayXml::pick($payload, 'ProcReturnCode') ?? '',
            errorMessage: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'ErrMsg'))
                ?? NestPayXml::stringOrNull(NestPayXml::pick($payload, 'mdErrorMsg')),
            orderId: NestPayXml::pick($payload, 'oid') ?? NestPayXml::pick($payload, 'ReturnOid') ?? '',
            amount: NestPayXml::pick($payload, 'amount'),
            clientId: NestPayXml::pick($payload, 'clientid'),
            transactionId: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'TransId')),
            authCode: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'AuthCode')),
            hostRefNum: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'HostRefNum')),
            installment: max(1, (int) $installment),
            mdStatus: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'mdStatus')),
            maskedPan: NestPayXml::stringOrNull(
                NestPayXml::pick($payload, 'MaskedPan') ?? NestPayXml::pick($payload, 'maskedCreditCard'),
            ),
            tranType: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'TranType')),
            hash: NestPayXml::pick($payload, 'HASH') ?? NestPayXml::pick($payload, 'hash') ?? '',
            raw: $payload,
            md: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'md')),
            xid: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'xid')),
            eci: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'eci')),
            cavv: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'cavv')),
            storeType: NestPayXml::stringOrNull(NestPayXml::pick($payload, 'storetype')),
        );
    }

    public function assertVerified(
        string $storeKey,
        string $clientId,
        string $expectedOrderId,
        int $expectedAmount,
        NestPayHash $hash,
    ): void {
        if (!$hash->verify($this->raw, $this->hash, $storeKey)) {
            throw new VerificationException('NestPay callback signature verification failed.', $this->raw);
        }

        if ($this->clientId !== null && $this->clientId !== '' && !hash_equals($clientId, $this->clientId)) {
            throw new VerificationException('NestPay callback clientId does not match.', $this->raw);
        }

        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('NestPay callback oid does not match.', $this->raw);
        }

        if ($this->amount !== null && $this->amount !== '') {
            if (Currency::toMinor($this->amount) !== $expectedAmount) {
                throw new VerificationException('NestPay callback amount does not match.', $this->raw);
            }
        }
    }

    public function isApproved(): bool
    {
        return $this->response === 'Approved' && $this->procReturnCode === '00';
    }

    public function isPreAuth(): bool
    {
        return strcasecmp((string) $this->tranType, 'PreAuth') === 0;
    }
}
