<?php

declare(strict_types=1);

return [
    'test' => [
        'token' => 'https://omccstb.turkcell.com.tr/paymentmanagement/rest',
        'api' => 'https://tpay-test.turkcell.com.tr/tpay/provision/services/restful/getCardToken',
        'three_d' => 'https://omccstb.turkcell.com.tr/paymentmanagement/rest/threeDSecure',
    ],
    'live' => [
        'token' => 'https://epayment.turkcell.com.tr/paymentmanagement/rest',
        'api' => 'https://tpay.turkcell.com.tr/tpay/provision/services/restful/getCardToken',
        'three_d' => 'https://epayment.turkcell.com.tr/paymentmanagement/rest/threeDSecure',
    ],
];
