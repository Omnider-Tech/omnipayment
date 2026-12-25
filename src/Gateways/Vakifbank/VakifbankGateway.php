<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank;

use OmniPayment\Gateways\PayFlex\PayFlexGateway;

final class VakifbankGateway extends PayFlexGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'vakifbank', 'vakifbank');
    }
}
