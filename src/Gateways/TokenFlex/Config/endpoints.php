<?php

declare(strict_types=1);

/**
 * TokenFlex uçları.
 * Test OAS/OIS kökleri kılavuz 1.0.6 ile aynıdır.
 * Canlı kökler TokenFlex tarafından talep üzerine iletilir; SDK config override ister.
 */
return [
    'test' => [
        'oas' => 'https://test-onlineauthapi.tokenflex.com.tr',
        'ois' => 'https://test-online-integration-service.tokenflex.com.tr/api/v1',
    ],
    'live' => [
        'oas' => '',
        'ois' => '',
    ],
];
