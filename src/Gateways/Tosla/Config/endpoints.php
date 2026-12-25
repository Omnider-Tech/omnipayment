<?php

declare(strict_types=1);

/**
 * Tosla (eski AKÖde) ödeme uçları.
 */
return [
    'test' => [
        'api' => 'https://prepentegrasyon.tosla.com/api/Payment',
        'three_d' => 'https://prepentegrasyon.tosla.com/api/Payment/ProcessCardForm',
        'host' => 'https://prepentegrasyon.tosla.com/api/Payment/threeDSecure',
    ],
    'live' => [
        'api' => 'https://entegrasyon.tosla.com/api/Payment',
        'three_d' => 'https://entegrasyon.tosla.com/api/Payment/ProcessCardForm',
        'host' => 'https://entegrasyon.tosla.com/api/Payment/threeDSecure',
    ],
];
