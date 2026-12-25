<?php

declare(strict_types=1);

namespace OmniPayment\Models\Response;

enum TransactionStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Authorized = 'authorized';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    case Captured = 'captured';
    case Reversed = 'reversed';
}
