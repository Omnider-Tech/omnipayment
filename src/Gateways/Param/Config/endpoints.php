<?php

declare(strict_types=1);

/**
 * Param SOAP, kart saklama, talimat ve 3D Host uçları.
 */
return [
    'test' => [
        'api' => 'https://test-dmz.param.com.tr/turkpos.ws/service_turkpos_test.asmx',
        'ks' => 'https://test-dmz.param.com.tr/out.ws/service_ks.asmx',
        'talimat' => 'https://test-dmz.param.com.tr/param.ws/service_talimat.asmx',
        'host_api' => 'https://test-pos.param.com.tr/to.ws/Service_Odeme.asmx',
        'host' => 'https://test-pos.param.com.tr/default.aspx',
    ],
    'live' => [
        'api' => 'https://posws.param.com.tr/turkpos.ws/service_turkpos_prod.asmx',
        'ks' => 'https://posws.param.com.tr/out.ws/service_ks.asmx',
        'talimat' => 'https://posws.param.com.tr/param.ws/service_talimat.asmx',
        'host_api' => 'https://pos.param.com.tr/Tahsilat/to.ws/Service_Odeme.asmx',
        'host' => 'https://pos.param.com.tr/Tahsilat/Default.aspx',
    ],
];
