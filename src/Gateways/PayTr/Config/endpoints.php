<?php

declare(strict_types=1);

/**
 * PayTR uçları. Test ve canlı aynı hostu kullanır; test_mode istek alanında gider.
 */
return [
    'test' => [
        'api' => 'https://www.paytr.com',
        'iframe' => 'https://www.paytr.com/odeme/guvenli',
        'direct' => 'https://www.paytr.com/odeme',
    ],
    'live' => [
        'api' => 'https://www.paytr.com',
        'iframe' => 'https://www.paytr.com/odeme/guvenli',
        'direct' => 'https://www.paytr.com/odeme',
    ],
];
