<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Garanti\Support\GarantiXml;
use OmniPayment\Gateways\Garanti\GarantiCurrency;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Hash\GarantiHash;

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
        public readonly ?string $terminalId,
        public readonly ?string $merchantId,
        public readonly ?string $transactionId,
        public readonly ?string $authCode,
        public readonly ?string $hostRefNum,
        public readonly int $installment,
        public readonly ?string $mdStatus,
        public readonly ?string $maskedPan,
        public readonly ?string $txnType,
        public readonly ?string $secureLevel,
        public readonly ?string $cavv,
        public readonly ?string $eci,
        public readonly ?string $xid,
        public readonly ?string $md,
        public readonly string $hashParams,
        public readonly string $hash,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for Garanti payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Garanti payment form verification.');
        }

        if (GarantiCurrency::tryFromRequest($request->currency) === null) {
            throw new VerificationException("Garanti currency [{$request->currency}] is not supported.");
        }

        $payload = $request->payload;
        $installment = GarantiXml::pick($payload, 'txninstallmentcount') ?? '';

        return new self(
            procReturnCode: GarantiXml::pick($payload, 'procreturncode') ?? '',
            errorMessage: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'errmsg'))
                ?? GarantiXml::stringOrNull(GarantiXml::pick($payload, 'mderrormessage')),
            orderId: GarantiXml::pick($payload, 'oid')
                ?? GarantiXml::pick($payload, 'orderid')
                ?? '',
            amount: GarantiXml::pick($payload, 'txnamount'),
            terminalId: GarantiXml::pick($payload, 'clientid')
                ?? GarantiXml::pick($payload, 'terminalid'),
            merchantId: GarantiXml::pick($payload, 'terminalmerchantid'),
            transactionId: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'transid'))
                ?? GarantiXml::stringOrNull(GarantiXml::pick($payload, 'hostrefnum')),
            authCode: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'authcode')),
            hostRefNum: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'hostrefnum')),
            installment: max(1, (int) $installment),
            mdStatus: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'mdstatus')),
            maskedPan: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'maskedPan'))
                ?? GarantiXml::stringOrNull(GarantiXml::pick($payload, 'cardnumbermasked')),
            txnType: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'txntype')),
            secureLevel: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'secure3dsecuritylevel')),
            cavv: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'cavv')),
            eci: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'eci')),
            xid: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'xid')),
            md: GarantiXml::stringOrNull(GarantiXml::pick($payload, 'md')),
            hashParams: GarantiXml::pick($payload, 'hashparams') ?? '',
            hash: GarantiXml::pick($payload, 'hash') ?? '',
            raw: $payload,
        );
    }

    public function assertVerified(
        string $storeKey,
        string $merchantId,
        string $terminalId,
        string $expectedOrderId,
        int $expectedAmount,
        GarantiHash $hash,
    ): void {
        $requiresHash = $this->procReturnCode === '00' || $this->mdStatus === '1';
        if ($requiresHash) {
            if ($this->hashParams === '' || $this->hash === '') {
                throw new VerificationException('Garanti callback hash is missing.', $this->raw);
            }

            $expected = $hash->generateCallback($this->raw, $this->hashParams, $storeKey);
            if (!$hash->verify($this->hash, $expected)) {
                throw new VerificationException('Garanti callback signature verification failed.', $this->raw);
            }
        } elseif ($this->hashParams !== '' && $this->hash !== '') {
            $expected = $hash->generateCallback($this->raw, $this->hashParams, $storeKey);
            if (!$hash->verify($this->hash, $expected)) {
                throw new VerificationException('Garanti callback signature verification failed.', $this->raw);
            }
        }

        if ($this->merchantId !== null && $this->merchantId !== '' && !hash_equals($merchantId, $this->merchantId)) {
            throw new VerificationException('Garanti callback merchantId does not match.', $this->raw);
        }

        if ($this->terminalId !== null && $this->terminalId !== '' && !hash_equals($terminalId, $this->terminalId)) {
            throw new VerificationException('Garanti callback terminalId does not match.', $this->raw);
        }

        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('Garanti callback orderId does not match.', $this->raw);
        }

        if ($this->amount !== null && $this->amount !== '') {
            if (GarantiXml::amountToMinor($this->amount) !== $expectedAmount) {
                throw new VerificationException('Garanti callback amount does not match.', $this->raw);
            }
        }
    }

    public function isApproved(bool $secure3d): bool
    {
        if ($this->procReturnCode !== '00') {
            return false;
        }

        if (!$secure3d) {
            return true;
        }

        return $this->mdStatus === '1';
    }

    public function isPreAuth(): bool
    {
        return strcasecmp((string) $this->txnType, 'preauth') === 0;
    }

    public function isClassicThreeD(): bool
    {
        $level = strtoupper((string) $this->secureLevel);
        if (in_array($level, ['3D_PAY', '3D_OOS_PAY', 'OOS_PAY'], true)) {
            return false;
        }
        if ($level === '3D') {
            return true;
        }

        return $this->mdStatus === '1'
            && $this->cavv !== null
            && $this->md !== null
            && $this->procReturnCode !== '00';
    }

    public function isThreeDAuthenticated(): bool
    {
        return $this->mdStatus === '1';
    }
}
