<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\QnbPayfor;

use OmniPayment\Gateways\PayFor\PayForGateway;

final class QnbPayforGateway extends PayForGateway
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'qnb', 'qnb_payfor');
    }
}
