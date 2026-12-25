<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank\Requests;

use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Denizbank\DenizbankCurrency;
use OmniPayment\Gateways\Denizbank\Support\InterPosResponse;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Support\Hash\InterPosHash;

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
        public readonly ?string $shopCode,
        public readonly ?string $transactionId,
        public readonly ?string $authCode,
        public readonly ?string $hostRefNum,
        public readonly int $installment,
        public readonly ?string $threeDStatus,
        public readonly ?string $maskedPan,
        public readonly ?string $txnType,
        public readonly ?string $secureType,
        public readonly ?string $md,
        public readonly ?string $eci,
        public readonly ?string $payerTxnId,
        public readonly ?string $payerAuthenticationCode,
        public readonly string $hash,
        public readonly array $raw,
    ) {
    }

    public static function fromVerifyRequest(PaymentFormVerifyRequest $request): self
    {
        if (trim($request->orderId) === '') {
            throw new VerificationException('orderId is required for DenizBank payment form verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for DenizBank payment form verification.');
        }

        if (DenizbankCurrency::tryFromRequest($request->currency) === null) {
            throw new VerificationException("DenizBank currency [{$request->currency}] is not supported.");
        }

        $payload = $request->payload;
        $installment = InterPosResponse::pick($payload, 'InstallmentCount') ?? '';

        return new self(
            procReturnCode: InterPosResponse::pick($payload, 'ProcReturnCode') ?? '',
            errorMessage: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'ErrorMessage')),
            orderId: InterPosResponse::pick($payload, 'OrderId') ?? '',
            amount: InterPosResponse::pick($payload, 'PurchAmount'),
            shopCode: InterPosResponse::pick($payload, 'ShopCode'),
            transactionId: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'TransId'))
                ?? InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'HostRefNum')),
            authCode: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'AuthCode')),
            hostRefNum: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'HostRefNum')),
            installment: max(1, (int) $installment),
            threeDStatus: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, '3DStatus'))
                ?? InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'mdStatus')),
            maskedPan: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'Pan')),
            txnType: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'TxnType')),
            secureType: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'SecureType')),
            md: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'MD')),
            eci: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'Eci')),
            payerTxnId: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'PayerTxnId')),
            payerAuthenticationCode: InterPosResponse::stringOrNull(InterPosResponse::pick($payload, 'PayerAuthenticationCode')),
            hash: InterPosResponse::pick($payload, 'HASH') ?? InterPosResponse::pick($payload, 'Hash') ?? '',
            raw: $payload,
        );
    }

    public function assertVerified(
        string $merchantPass,
        string $shopCode,
        string $expectedOrderId,
        int $expectedAmount,
        InterPosHash $hash,
    ): void {
        if (!$hash->hashParamsIncludeOrderId($this->raw)) {
            throw new VerificationException('DenizBank callback HASHPARAMS must include OrderId.', InterPosResponse::sanitize($this->raw));
        }

        $expected = $hash->generateCallback($this->raw, $merchantPass);
        if (!$hash->verify($this->hash, $expected)) {
            throw new VerificationException('DenizBank callback signature verification failed.', InterPosResponse::sanitize($this->raw));
        }

        if ($this->shopCode !== null && $this->shopCode !== '' && !hash_equals($shopCode, $this->shopCode)) {
            throw new VerificationException('DenizBank callback ShopCode does not match.', InterPosResponse::sanitize($this->raw));
        }

        if ($this->orderId === '' || !hash_equals($expectedOrderId, $this->orderId)) {
            throw new VerificationException('DenizBank callback OrderId does not match.', InterPosResponse::sanitize($this->raw));
        }

        if ($this->amount !== null && $this->amount !== '') {
            $minor = InterPosResponse::amountToMinor($this->amount);
            if ($minor !== $expectedAmount) {
                throw new VerificationException('DenizBank callback amount does not match.', InterPosResponse::sanitize($this->raw));
            }
        }
    }

    public function isApproved(): bool
    {
        return $this->procReturnCode === '00';
    }

    public function isThreeDAuthenticated(): bool
    {
        return in_array((string) $this->threeDStatus, ['1', '2', '3', '4'], true);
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

        return $this->md !== null && $this->procReturnCode !== '00';
    }

    public function isPreAuth(): bool
    {
        return strcasecmp((string) $this->txnType, 'PreAuth') === 0;
    }
}
