<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\QnbNestpay;

use OmniPayment\Gateways\NestPay\NestPayGateway;

final class QnbNestpayGateway extends NestPayGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'finansbank', 'qnb_nestpay');
    }
}
