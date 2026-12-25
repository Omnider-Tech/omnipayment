<?php

declare(strict_types=1);

/**
 * Alternatif Bank NestPay kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/alternatifbank_nestpay.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve ALTERNATIFBANK_NESTPAY_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\NestPay\NestPayCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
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

$clientId = getenv('ALTERNATIFBANK_NESTPAY_CLIENT_ID') ?: '';
$storeKey = getenv('ALTERNATIFBANK_NESTPAY_STORE_KEY') ?: '';
$username = getenv('ALTERNATIFBANK_NESTPAY_USERNAME') ?: '';
$password = getenv('ALTERNATIFBANK_NESTPAY_PASSWORD') ?: '';
$runLive = getenv('ALTERNATIFBANK_NESTPAY_RUN_EXAMPLES') === '1'
    && $clientId !== ''
    && $storeKey !== '';

$successUrl = getenv('ALTERNATIFBANK_NESTPAY_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('ALTERNATIFBANK_NESTPAY_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/alternatifbank_nestpay.php içindedir. Canlı istek için kimlik bilgileri ve ALTERNATIFBANK_NESTPAY_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'client_id' => $clientId,
    'store_key' => $storeKey,
    'test_mode' => getenv('ALTERNATIFBANK_NESTPAY_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
if ($username !== '' && $password !== '') {
    $config['username'] = $username;
    $config['password'] = $password;
}

$notifyUrl = getenv('ALTERNATIFBANK_NESTPAY_NOTIFY_URL') ?: '';
if ($notifyUrl !== '') {
    $config['notify_url'] = $notifyUrl;
}

$storeType = getenv('ALTERNATIFBANK_NESTPAY_STORE_TYPE') ?: '';
if ($storeType !== '') {
    $config['store_type'] = $storeType;
}
if (getenv('ALTERNATIFBANK_NESTPAY_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}
$clientIp = getenv('ALTERNATIFBANK_NESTPAY_CLIENT_IP') ?: '';
if ($clientIp !== '') {
    $config['client_ip'] = $clientIp;
}

$client = PaymentClient::alternatifbankNestpay($config);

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

$card = new Card('4546711234567894', '12', '26', '000');
// Klasik 3D: createThreeDForm() kart ister. store_type=3d_pay ise 3D Pay formu üretilir.
// $threeD = $client->createThreeDForm(new ThreeDFormRequest(
//     amount: $amount,
//     card: $card,
//     successUrl: $successUrl,
//     failureUrl: $errorUrl,
//     order: new Order($orderId . '-3D'),
// ));
// echo $threeD->html;
// $verified = $client->verify(new VerifyRequest(
//     payload: $_POST,
//     verifyEnrollmentRequestId: $orderId . '-3D',
//     amount: $amount,
// ));

// Non3D satış allow_non_secure ister.
// $nonSecure = $client->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '-NS'),
//     clientIp: getenv('ALTERNATIFBANK_NESTPAY_CLIENT_IP') ?: '127.0.0.1',
// ));

// $history = $client->queryDetailed(new QueryDetailedRequest(orderId: $orderId));
// $recurring = $client->createRecurring(new RecurringRequest(
//     amount: $amount,
//     card: $card,
//     frequencyType: 'Month',
//     frequency: 1,
//     installmentCount: 3,
//     triggerDate: '20260101',
//     order: new Order($orderId . '-REC'),
// ));
// $recurringId = (string) ($recurring->raw['recurringId'] ?? '');
// $plan = $client->queryRecurring(new RecurringQueryRequest(batchOrderId: $recurringId));
// $client->updateRecurring(new RecurringUpdateRequest(batchOrderId: $recurringId, status: 'cancel'));
