<?php

declare(strict_types=1);

return [
    'test' => [
        'api' => 'https://entegrasyon.paratika.com.tr/paratika/api/v2',
        'hpp' => 'https://entegrasyon.paratika.com.tr/payment',
        'sale3d' => 'https://entegrasyon.paratika.com.tr/paratika/api/v2/post/sale3d',
        'auth3d' => 'https://entegrasyon.paratika.com.tr/paratika/api/v2/post/auth3d',
    ],
    'live' => [
        'api' => 'https://vpos.paratika.com.tr/paratika/api/v2',
        'hpp' => 'https://vpos.paratika.com.tr/payment',
        'sale3d' => 'https://vpos.paratika.com.tr/paratika/api/v2/post/sale3d',
        'auth3d' => 'https://vpos.paratika.com.tr/paratika/api/v2/post/auth3d',
    ],
];
