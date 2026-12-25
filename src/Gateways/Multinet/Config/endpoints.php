<?php

declare(strict_types=1);

/**
 * Multinet uçları.
 * Test 3D adresi 1.1.4 §1.3 ve TEST Postman ile aynıdır.
 * Canlı 3D adresi 1.1.4'te yoktur; Mealbox canlı kullanımı referans alınmıştır.
 * REST kökleri Login / RefreshToken PDF'lerinden alınmıştır.
 */
return [
    'test' => [
        'payment' => 'https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment',
        'api' => 'https://test-posvent-rest.inventiv.services',
        'login' => 'https://test-posvent-rest.inventiv.services/RegisterService/Login',
        'refresh' => 'https://test-posvent-rest.inventiv.services/RegisterService/RefreshToken',
        'query' => 'https://test-posvent-rest.inventiv.services/OnlinePaymentService/GetValidTransactionInfo',
        'rollback' => 'https://test-posvent-rest.inventiv.services/OnlinePaymentService/RollbackWithSign',
    ],
    'live' => [
        'payment' => 'https://multiwebpos.multinet.com.tr/ThreeDPayment/ThreeDPayment',
        'api' => 'https://webservices.multinet.com.tr/acquiring.rest',
        'login' => 'https://webservices.multinet.com.tr/acquiring.rest/RegisterService/Login',
        'refresh' => 'https://webservices.multinet.com.tr/acquiring.rest/RegisterService/RefreshToken',
        'query' => 'https://webservices.multinet.com.tr/acquiring.rest/OnlinePaymentService/GetValidTransactionInfo',
        'rollback' => 'https://webservices.multinet.com.tr/acquiring.rest/OnlinePaymentService/RollbackWithSign',
    ],
];
