<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Models\Response\PaymentFormResponse as PaymentFormResponseModel;
use OmniPayment\Support\ThreeDFormBuilder;

final class PaymentFormResponse
{
    /**
     * @param array<string, string> $fields
     */
    public static function fromFields(
        string $action,
        array $fields,
        string $orderId,
        int $amount,
        ThreeDFormBuilder $formBuilder,
    ): PaymentFormResponseModel {
        return new PaymentFormResponseModel(
            action: $action,
            html: $formBuilder->build($action, $fields, 'Vakıf Katılım'),
            fields: $fields,
            orderId: $orderId,
            amount: $amount,
        );
    }
}
