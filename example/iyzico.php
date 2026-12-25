<?php

declare(strict_types=1);

/**
 * iyzico kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/iyzico.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve IYZICO_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\PaymentClient;

$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}

$apiKey = getenv('IYZICO_API_KEY') ?: '';
$secretKey = getenv('IYZICO_SECRET_KEY') ?: '';
$runLive = getenv('IYZICO_RUN_EXAMPLES') === '1'
    && $apiKey !== ''
    && $secretKey !== '';

$successUrl = getenv('IYZICO_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('IYZICO_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/iyzico.php içindedir. Canlı istek için kimlik bilgileri ve IYZICO_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'api_key' => $apiKey,
    'secret_key' => $secretKey,
    'test_mode' => getenv('IYZICO_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'buyer' => [
        'id' => 'BY789',
        'name' => 'John',
        'surname' => 'Doe',
        'identityNumber' => '74300864791',
        'email' => 'buyer@example.com',
        'gsmNumber' => '+905350000000',
        'registrationAddress' => 'Istanbul',
        'city' => 'Istanbul',
        'country' => 'Turkey',
    ],
];

$apiBaseUrl = getenv('IYZICO_API_BASE_URL') ?: '';
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::iyzico($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
));
echo $form->html;

if ($_GET !== [] || $_POST !== []) {
    $payload = $_POST !== [] ? $_POST : $_GET;
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $payload,
        orderId: $orderId,
        amount: $amount,
    ));
    echo $paid->status->value . PHP_EOL;
} else {
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: [],
        orderId: $orderId,
        amount: $amount,
    ));
    echo $paid->status->value . PHP_EOL;
}

$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
echo ($query->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

$paymentId = (string) ($query->transactions[0]['transactionid'] ?? $orderId);
$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: $paymentId,
));
echo $cancel->status->value . PHP_EOL;

// Ön provizyon ayrı siparişte denenir.
// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: '24478123',
//     amount: $amount,
// ));
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $paymentId,
//     amount: 5000,
//     orderId: $orderId,
// ));
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $paymentId,
//     orderId: $orderId,
// ));
