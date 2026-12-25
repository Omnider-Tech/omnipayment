<?php

declare(strict_types=1);

/**
 * Garanti BBVA sanal POS uçları.
 * Ortak ödeme: gt3dengine. XML API: VPServlet.
 */
return [
    'test' => [
        'payment' => 'https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine',
        'api' => 'https://sanalposprovtest.garantibbva.com.tr/VPServlet',
    ],
    'live' => [
        'payment' => 'https://sanalposprov.garanti.com.tr/servlet/gt3dengine',
        'api' => 'https://sanalposprov.garanti.com.tr/VPServlet',
    ],
];
