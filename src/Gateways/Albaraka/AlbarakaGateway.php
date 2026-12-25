<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Albaraka;

use OmniPayment\Gateways\PosNetV1\PosNetV1Gateway;

final class AlbarakaGateway extends PosNetV1Gateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'albaraka', 'albaraka');
    }
}
