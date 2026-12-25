<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Response\DeleteCardResponse;

interface SupportsCardDeletion
{
    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse;
}
