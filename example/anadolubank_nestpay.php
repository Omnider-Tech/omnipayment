<?php

declare(strict_types=1);

/**
 * Anadolubank NestPay kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/anadolubank_nestpay.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve ANADOLUBANK_NESTPAY_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\NestPay\NestPayCurrency;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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

$clientId = getenv('ANADOLUBANK_NESTPAY_CLIENT_ID') ?: '';
$storeKey = getenv('ANADOLUBANK_NESTPAY_STORE_KEY') ?: '';
$username = getenv('ANADOLUBANK_NESTPAY_USERNAME') ?: '';
$password = getenv('ANADOLUBANK_NESTPAY_PASSWORD') ?: '';
$runLive = getenv('ANADOLUBANK_NESTPAY_RUN_EXAMPLES') === '1'
    && $clientId !== ''
    && $storeKey !== '';

$successUrl = getenv('ANADOLUBANK_NESTPAY_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('ANADOLUBANK_NESTPAY_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/anadolubank_nestpay.php içindedir. Canlı istek için kimlik bilgileri ve ANADOLUBANK_NESTPAY_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'client_id' => $clientId,
    'store_key' => $storeKey,
    'test_mode' => getenv('ANADOLUBANK_NESTPAY_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
if ($username !== '' && $password !== '') {
    $config['username'] = $username;
    $config['password'] = $password;
}

$notifyUrl = getenv('ANADOLUBANK_NESTPAY_NOTIFY_URL') ?: '';
if ($notifyUrl !== '') {
    $config['notify_url'] = $notifyUrl;
}

$client = PaymentClient::anadolubankNestpay($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: NestPayCurrency::Try->value,
    customerEmail: 'ali@ornek.com',
));
// Dövizli POS: currency: NestPayCurrency::Usd->value  → currency 840
// EUR 978, GBP 826, JPY 392, RUB 643. TL, TRY ile aynıdır. Verilmezse TRY gider.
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

if ($username === '' || $password === '') {
    return;
}

$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
echo ($query->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: $orderId,
));
echo $cancel->status->value . PHP_EOL;

// Ön provizyon ayrı siparişte denenir.
// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: 'SIP-10046',
//     amount: $amount,
// ));
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $orderId,
//     amount: 5000,
//     orderId: $orderId,
// ));

// Satış: pay() ortak ödeme formunu raw içinde döner. Ayrı bir sipariş no kullanın.
// $pending = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
// ));
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     orderId: $orderId,
// ));
