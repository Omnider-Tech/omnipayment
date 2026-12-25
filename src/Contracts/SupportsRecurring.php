<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\RecurringQueryResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;

interface SupportsRecurring
{
    public function createRecurring(RecurringRequest $request): PaymentResponse;

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse;

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse;
}
