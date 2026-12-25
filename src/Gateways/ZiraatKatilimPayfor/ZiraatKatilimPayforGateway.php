<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\ZiraatKatilimPayfor;

use OmniPayment\Gateways\PayFor\PayForGateway;

final class ZiraatKatilimPayforGateway extends PayForGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'ziraat_katilim', 'ziraat_katilim_payfor');
    }
}
