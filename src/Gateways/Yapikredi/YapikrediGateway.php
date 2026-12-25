<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Yapikredi;

use OmniPayment\Gateways\PosNet\PosNetGateway;

final class YapikrediGateway extends PosNetGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'yapikredi', 'yapikredi');
    }
}
