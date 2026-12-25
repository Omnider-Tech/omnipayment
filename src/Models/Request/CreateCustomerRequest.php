<?php

declare(strict_types=1);

namespace OmniPayment\Models\Request;

final class CreateCustomerRequest
{
    public function __construct(
        public readonly string $customerNumber,
        public readonly string $name,
        public readonly ?string $email = null,
        public readonly ?string $phone = null,
        public readonly ?string $mobilePhone = null,
        public readonly ?string $fatherName = null,
        public readonly ?string $address = null,
        public readonly ?string $cityName = null,
        public readonly ?string $townName = null,
    ) {
    }
}
