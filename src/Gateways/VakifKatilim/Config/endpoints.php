<?php

declare(strict_types=1);

/**
 * Vakıf Katılım sanal POS uçları.
 * Ortak ödeme: CommonPaymentPage. 3D Model ve XML API: VirtualPOS.Gateway/Home.
 * Bankanın herkese açık ayrı bir test ucu yoktur.
 */
return [
    'test' => [
        'payment' => 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage',
        'api' => 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home',
    ],
    'live' => [
        'payment' => 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage',
        'api' => 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home',
    ],
];
