<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\TokenizeResponse;

interface SupportsTokenization
{
    public function createCustomer(CreateCustomerRequest $request): CustomerResponse;

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse;

    public function tokenize(TokenizeRequest $request): TokenizeResponse;

    public function updateCard(UpdateCardRequest $request): TokenizeResponse;
}
