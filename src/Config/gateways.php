<?php

declare(strict_types=1);

use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Gateways\Vakifbank\VakifbankGateway;

return [
    'vakifbank' => VakifbankGateway::class,
    'setcard' => SetcardGateway::class,
    'multinet' => MultinetGateway::class,
];
