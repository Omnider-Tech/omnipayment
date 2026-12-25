<?php

declare(strict_types=1);

namespace OmniPayment\Contracts;

interface SupportsWebhookAcknowledgement
{
    public function webhookAcknowledgement(bool $handled = true): string;

    public function webhookAcknowledgementContentType(): string;
}
