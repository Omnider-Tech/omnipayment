<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Response\ListCardsResponse;

interface SupportsCardList
{
    public function listCards(ListCardsRequest $request): ListCardsResponse;
}
