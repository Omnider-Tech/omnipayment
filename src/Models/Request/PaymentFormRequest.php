<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

use OmniPayment\Models\Order;

final class PaymentFormRequest
{
    /**
     * @param array<string, mixed>|null $buyer
     * @param array<string, mixed>|null $billingAddress
     * @param array<string, mixed>|null $shippingAddress
     * @param list<array<string, mixed>>|null $basketItems
     */
    public function __construct(
        public readonly int $amount,
        public readonly Order $order,
        public readonly string $successUrl,
        public readonly string $errorUrl,
        public readonly string $currency = 'TRY',
        public readonly ?string $clientIp = null,
        public readonly ?string $customerEmail = null,
        public readonly ?array $buyer = null,
        public readonly ?array $billingAddress = null,
        public readonly ?array $shippingAddress = null,
        public readonly ?array $basketItems = null,
        public readonly ?string $cardUserKey = null,
    ) {
    }
}
