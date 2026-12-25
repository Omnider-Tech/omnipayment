<?php

declare(strict_types=1);

/**
 * Setcard uçları.
 * Test API kökleri 1.3 PDF ve Mealbox test_account ile aynıdır.
 * Canlı API kökleri PDF'te yoktur; Mealbox canlı kullanımı referans alınmıştır.
 * Web 1.2 form adresi PDF örneğidir; Mealbox bu yüzeyi kullanmaz.
 */
return [
    'test' => [
        'web_gate' => 'https://setcard.com.tr/qrGate',
        'web_preprod' => 'https://apitest.setcard.com.tr/VirtualPayment/',
        'api' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/',
        'payment' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/',
        'create_qr' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/CreateQRCode',
        'order_query' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
        'order_query_detailed' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQueryDetailed',
        'reversal' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/ReversalTransaction',
        'cancel' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/CancelTransaction',
        'partial_cancel' => 'https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/PartialCancelTransaction',
    ],
    'live' => [
        'web_gate' => 'https://setcard.com.tr/qrGate',
        'web_preprod' => '',
        'api' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/',
        'payment' => 'https://api.setcard.com.tr/VirtualPaymentServices/Payment/',
        'create_qr' => 'https://api.setcard.com.tr/VirtualPaymentServices/Payment/CreateQRCode',
        'order_query' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQuery',
        'order_query_detailed' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/OrderQueryDetailed',
        'reversal' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/ReversalTransaction',
        'cancel' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/CancelTransaction',
        'partial_cancel' => 'https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/PartialCancelTransaction',
    ],
];
