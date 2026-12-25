<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\EnparaPayfor;

use OmniPayment\Gateways\PayFor\PayForGateway;

final class EnparaPayforGateway extends PayForGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'enpara', 'enpara_payfor');
    }
}
