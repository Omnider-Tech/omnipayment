<?php

declare(strict_types=1);

/**
 * Akbank yeni sanal POS uçları.
 * Kaynak: yasinkuyu/omnipay-akbank. API kökü bazı sürücülerde /transaction/process alır;
 * api_base_url ile override edilir.
 */
return [
    'test' => [
        'payment' => 'https://virtualpospaymentgatewaypre.akbank.com/payhosting',
        'api' => 'https://apipre.akbank.com/api/v1/payment/virtualpos',
    ],
    'live' => [
        'payment' => 'https://virtualpospaymentgateway.akbank.com/payhosting',
        'api' => 'https://api.akbank.com/api/v1/payment/virtualpos',
    ],
];
