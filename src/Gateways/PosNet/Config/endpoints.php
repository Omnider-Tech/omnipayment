<?php

declare(strict_types=1);

return [
    'banks' => [
        'yapikredi' => [
            'test' => [
                'api' => 'https://setmpos.ykb.com/PosnetWebService/XML',
                'gateway_3d' => 'https://setmpos.ykb.com/3DSWebService/YKBPaymentService',
            ],
            'live' => [
                'api' => 'https://posnet.yapikredi.com.tr/PosnetWebService/XML',
                'gateway_3d' => 'https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService',
            ],
        ],
    ],
];
