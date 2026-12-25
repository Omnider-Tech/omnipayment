<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\SekerbankNestpay;

use OmniPayment\Gateways\NestPay\NestPayGateway;

final class SekerbankNestpayGateway extends NestPayGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'sekerbank', 'sekerbank_nestpay');
    }
}
