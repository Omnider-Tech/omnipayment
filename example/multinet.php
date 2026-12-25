<?php

declare(strict_types=1);

/**
 * Multinet kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/multinet.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve MULTINET_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 *
 * Tek tahsilat için createPaymentForm() veya pay() kullanın; ikisini aynı
 * order.id ile art arda çağırmayın. transferClientRequestRefNo benzersiz olmalıdır.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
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

$merchantId = getenv('MULTINET_MERCHANT_ID') ?: '';
$terminalId = getenv('MULTINET_TERMINAL_ID') ?: '';
$saltKey = getenv('MULTINET_SALT_KEY') ?: '';
$token = getenv('MULTINET_TOKEN') ?: '';
$appToken = getenv('MULTINET_APP_TOKEN') ?: '';
$email = getenv('MULTINET_EMAIL') ?: '';
$password = getenv('MULTINET_PASSWORD') ?: '';
$runLive = getenv('MULTINET_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $terminalId !== ''
    && $saltKey !== ''
    && ($token !== '' || ($appToken !== '' && $email !== '' && $password !== ''));

$successUrl = getenv('MULTINET_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('MULTINET_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'order-1001';
$amount = 1000;

if (!$runLive) {
    echo "Örnekler example/multinet.php içindedir. Canlı istek için kimlik bilgileri ve MULTINET_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'terminal_id' => $terminalId,
    'salt_key' => $saltKey,
    'merchant_product_id' => 142,
    'test_mode' => getenv('MULTINET_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
if ($token !== '') {
    $config['token'] = $token;
} else {
    $config['app_token'] = $appToken;
    $config['email'] = $email;
    $config['password'] = $password;
}

$paymentUrl = getenv('MULTINET_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('MULTINET_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::multinet($config);

// ---------------------------------------------------------------------------
// 3D form: kart / cüzdan / OTP Multinet sayfasında alınır
// requestId ve transferClientRequestRefNo saklanır
// ---------------------------------------------------------------------------
$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
));
// PaymentFormResponse örneği:
// action: https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment
// orderId: order-1001
// amount: 1000
// fields.requestId: aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee
// fields.transferClientRequestRefNo: order-1001
// html: <form method="post" action="...ThreeDPayment">...</form>
$requestId = $form->fields['requestId'];
echo $form->html;

// Alternatif: pay() aynı formu raw içinde döner. Ayrı bir sipariş no kullanın.
// $pending = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('order-1002'),
// ));
// PaymentResponse örneği:
// success: true
// status: pending
// orderId: order-1002
// raw.html: <form method="post" action="...ThreeDPayment">...</form>
// raw.requestId: bbbbbbbb-cccc-4ddd-8eee-ffffffffffff
// raw.transferClientRequestRefNo: order-1002
// echo $pending->raw['html'];

if ($_GET !== [] || $_POST !== []) {
    $payload = $_POST !== [] ? $_POST : $_GET;
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $payload,
        orderId: $orderId,
        amount: $amount,
        requestId: $requestId,
    ));
    // PaymentResponse örneği:
    // success: true
    // status: paid
    // transactionId: 59524257
    echo $paid->status->value . PHP_EOL;
} else {
    // Tarayıcı dönmezse boş payload ile sorguya düşülür.
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: [],
        orderId: $orderId,
        amount: $amount,
    ));
    // Kayıt yoksa: success=false, status=pending, resultCode=65510
    echo $paid->status->value . PHP_EOL;
}

// Sorgu. 65510 / 22161 pending sayılır. amount verilirse tutar eşleşmelidir.
$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
// QueryResponse örneği:
// success: true
// pending: false
// status: paid
// transactions: [
//   [orderId: order-1001, transactionid: 59524257, amount: 1000, cancelable: true, isRefundable: true]
// ]
echo ($query->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

$transactionId = (string) ($query->transactions[0]['transactionid'] ?? '');

// İade ancak satış paid olduktan sonra denenir.
$partial = $client->partialRefund(new PartialRefundRequest(
    referenceTransactionId: $transactionId,
    amount: 500,
    orderId: $orderId,
));
// PartialRefundResponse örneği:
// success: true
// status: refunded
// transactionId: 7001
echo $partial->status->value . PHP_EOL;

// Kalan tutar için tam iade / iptal ayrı bir satışta denenmelidir.
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $transactionId,
//     orderId: $orderId,
// ));
// RefundResponse örneği:
// success: true
// status: cancelled | refunded
// transactionId: 7001

// Teknik iptal client referansı ister; satış kaydı oluşmadan kullanılır.
// $reversal = $client->reversal(new ReversalRequest(
//     referenceTransactionId: 'order-1003',
//     orderId: 'order-1003',
// ));
// ReversalResponse örneği:
// success: true
// status: reversed
