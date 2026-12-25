<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Card;
use OmniPayment\Models\Customer;
use OmniPayment\Models\Order;

final class PaymentRequest
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency = 'TRY',
        public readonly ?Card $card = null,
        public readonly ?Order $order = null,
        public readonly ?Customer $customer = null,
        public readonly ?string $clientIp = null,
        public readonly int $installment = 1,
        public readonly ?string $transactionId = null,
        public readonly ?string $eci = null,
        public readonly ?string $cavv = null,
        public readonly ?string $mpiTransactionId = null,
        public readonly ?string $panCode = null,
        public readonly ?string $customerNumber = null,
        public readonly ?int $surchargeAmount = null,
        public readonly ?string $paymentCode = null,
        public readonly ?int $salesMediaType = null,
        public readonly ?int $applicationId = null,
        public readonly ?bool $useStoredCard = null,
        public readonly ?string $balanceTransferId = null,
        public readonly ?int $productId = null,
        public readonly ?int $walletId = null,
        public readonly ?string $phone = null,
        public readonly ?string $otpCode = null,
    ) {
    }

    public function isThreeDProvision(): bool
    {
        return $this->eci !== null && $this->cavv !== null && $this->mpiTransactionId !== null;
    }

    public function isTokenPayment(): bool
    {
        return $this->panCode !== null && $this->panCode !== ''
            && $this->customerNumber !== null && $this->customerNumber !== '';
    }
}
