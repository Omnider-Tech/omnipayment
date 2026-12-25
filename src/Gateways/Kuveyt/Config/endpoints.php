<?php

declare(strict_types=1);

/**
 * Kuveyt Türk sanal POS uçları.
 * 3D kart doğrulama: ThreeDModelPayGate. Provizyon: ThreeDModelProvisionGate.
 * İptal / iade / sorgu SOAP: VirtualPosService.svc/Basic.
 */
return [
    'test' => [
        'payment' => 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home',
        'query' => 'https://boatest.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic',
    ],
    'live' => [
        'payment' => 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/Home',
        'query' => 'https://boa.kuveytturk.com.tr/BOA.Integration.WCFService/BOA.Integration.VirtualPos/VirtualPosService.svc/Basic',
    ],
];
