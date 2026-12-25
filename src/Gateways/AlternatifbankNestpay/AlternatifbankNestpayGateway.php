<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\AlternatifbankNestpay;

use OmniPayment\Gateways\NestPay\NestPayGateway;

final class AlternatifbankNestpayGateway extends NestPayGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'alternatifbank', 'alternatifbank_nestpay');
    }
}
