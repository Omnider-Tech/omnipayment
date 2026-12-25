<?php

declare(strict_types=1);

/**
 * NestPay (EST / Payten) uçları.
 * Test ortamı Payten ortak testidir. Canlı uç bankaya göredir.
 */
return [
    'test' => [
        'payment' => 'https://entegrasyon.asseco-see.com.tr/fim/est3Dgate',
        'api' => 'https://entegrasyon.asseco-see.com.tr/fim/api',
    ],
    'banks' => [
        'akbank' => [
            'payment' => 'https://www.sanalakpos.com/fim/est3Dgate',
            'api' => 'https://www.sanalakpos.com/fim/api',
        ],
        'isbank' => [
            'payment' => 'https://sanalpos.isbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.isbank.com.tr/fim/api',
        ],
        'halkbank' => [
            'payment' => 'https://sanalpos.halkbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.halkbank.com.tr/fim/api',
        ],
        'ziraat' => [
            'payment' => 'https://sanalpos2.ziraatbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos2.ziraatbank.com.tr/fim/api',
        ],
        'teb' => [
            'payment' => 'https://sanalpos.teb.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.teb.com.tr/fim/api',
        ],
        'finansbank' => [
            'payment' => 'https://www.fbwebpos.com/fim/est3Dgate',
            'api' => 'https://www.fbwebpos.com/fim/api',
        ],
        'qnb' => [
            'payment' => 'https://www.fbwebpos.com/fim/est3Dgate',
            'api' => 'https://www.fbwebpos.com/fim/api',
        ],
        'ingbank' => [
            'payment' => 'https://sanalpos.ingbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.ingbank.com.tr/fim/api',
        ],
        'sekerbank' => [
            'payment' => 'https://sanalpos.sekerbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.sekerbank.com.tr/fim/api',
        ],
        'anadolubank' => [
            'payment' => 'https://anadolusanalpos.est.com.tr/fim/est3Dgate',
            'api' => 'https://anadolusanalpos.est.com.tr/fim/api',
        ],
        'alternatifbank' => [
            'payment' => 'https://sanalpos.alternatifbank.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.alternatifbank.com.tr/fim/api',
        ],
        'turkiyefinans' => [
            'payment' => 'https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate',
            'api' => 'https://sanalpos.turkiyefinans.com.tr/fim/api',
        ],
    ],
];
