<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\HalkbankNestpay;

use OmniPayment\Gateways\NestPay\NestPayGateway;

final class HalkbankNestpayGateway extends NestPayGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'halkbank', 'halkbank_nestpay');
    }
}
