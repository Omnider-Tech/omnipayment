<?php

declare(strict_types=1);

/**
 * PayFor uçları. Test ve canlı uç bankaya göredir.
 * Enpara, QNB PayFor uçlarını kullanır.
 */
return [
    'banks' => [
        'qnb' => [
            'mbr_id' => '5',
            'test' => [
                'payment' => 'https://vpostest.qnb.com.tr/Gateway/3DHost.aspx',
                'api' => 'https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
            'live' => [
                'payment' => 'https://vpos.qnb.com.tr/Gateway/3DHost.aspx',
                'api' => 'https://vpos.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
        ],
        'enpara' => [
            'mbr_id' => '5',
            'test' => [
                'payment' => 'https://vpostest.qnb.com.tr/Gateway/3DHost.aspx',
                'api' => 'https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
            'live' => [
                'payment' => 'https://vpos.qnb.com.tr/Gateway/3DHost.aspx',
                'api' => 'https://vpos.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
        ],
        'ziraat_katilim' => [
            'mbr_id' => '12',
            'test' => [
                'payment' => 'https://payfortestziraatkatilim.cordisnetwork.com/Mpi/3DHost.aspx',
                'api' => 'https://payfortestziraatkatilim.cordisnetwork.com/Mpi/XMLGate.aspx',
            ],
            'live' => [
                'payment' => 'https://vpos.ziraatkatilim.com.tr/Mpi/3Dhost.aspx',
                'api' => 'https://vpos.ziraatkatilim.com.tr/Mpi/XMLGate.aspx',
            ],
        ],
    ],
];
