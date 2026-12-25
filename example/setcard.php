<?php

declare(strict_types=1);

/**
 * Setcard kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/setcard.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve SETCARD_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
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

$merchantId = getenv('SETCARD_MERCHANT_ID') ?: '';
$terminalId = getenv('SETCARD_TERMINAL_ID') ?: '';
$storeKey = getenv('SETCARD_STORE_KEY') ?: '';
$runLive = getenv('SETCARD_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $terminalId !== ''
    && $storeKey !== '';

$successUrl = getenv('SETCARD_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('SETCARD_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'order-1001';
$amount = 4387;

if (!$runLive) {
    echo "Örnekler example/setcard.php içindedir. Canlı istek için kimlik bilgileri ve SETCARD_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::setcard([
    'merchant_id' => $merchantId,
    'terminal_id' => $terminalId,
    'store_key' => $storeKey,
    'test_mode' => getenv('SETCARD_TEST_MODE') !== 'false',
    'channel' => 2,
]);

// ---------------------------------------------------------------------------
// API QR: CreateQRCode → pending + QR → OrderQuery polling
// ---------------------------------------------------------------------------
$qr = $client->pay(new PaymentRequest(
    amount: $amount,
    currency: 'TRY',
    order: new Order($orderId),
));
// PaymentResponse örneği:
// success: true
// status: pending
// orderId: order-1001
// transactionId: 72611509054037344571
// qrCode: 60000150726115090540373445710000438759
echo $qr->status->value . ' ' . $qr->qrCode . PHP_EOL;

$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
// QueryResponse örneği:
// success: true
// pending: false
// status: paid
// transactions: [
//   [orderId: order-1001, orderstatus: Approved, transactionid: 56947389257843907574]
// ]
echo ($query->status ?? '') . PHP_EOL;

$transactionId = (string) ($query->transactions[0]['transactionid'] ?? $qr->transactionId ?? '');

// ---------------------------------------------------------------------------
// Sipariş detay: satış, iade toplamı, net tutar
// ---------------------------------------------------------------------------
$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
// QueryDetailedResponse örneği:
// success: true
// status: paid
// transactionAmount: 4387
// refundTransactionAmount: 0
// netTransactionAmount: 4387
// refunds: []
echo (string) $detail->netTransactionAmount . PHP_EOL;

// ---------------------------------------------------------------------------
// Web 1.2: qrGate formu → callback hash → OrderQuery teyidi
// ---------------------------------------------------------------------------
$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    clientIp: '192.168.1.1',
    customerEmail: 'test@test.com',
));
// PaymentFormResponse örneği:
// action: https://setcard.com.tr/qrGate
// orderId: order-1001
// amount: 4387
// html: <form method="post" action="https://setcard.com.tr/qrGate">...</form>
echo $form->html;

if ($_POST !== []) {
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
    // PaymentResponse örneği:
    // success: true
    // status: paid
    // transactionId: 56947389257843907574
    echo $paid->status->value . PHP_EOL;
}

// ---------------------------------------------------------------------------
// İade, kısmi iade, teknik iptal
// referenceTransactionId = OrderQuery transactionid
// ---------------------------------------------------------------------------
$partial = $client->partialRefund(new PartialRefundRequest(
    referenceTransactionId: $transactionId,
    amount: 550,
    orderId: $orderId,
));
// PartialRefundResponse örneği:
// success: true
// status: refunded
// transactionId: 72134386851555600656
// resultCode: 0

$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $transactionId,
    orderId: $orderId,
));
// RefundResponse örneği:
// success: true
// status: refunded
// transactionId: 72134386851555600656
// resultCode: 0

$reversal = $client->reversal(new ReversalRequest(
    referenceTransactionId: $transactionId,
    orderId: $orderId,
));
// ReversalResponse örneği:
// success: true
// status: reversed
// transactionId: 72134386851555600656
// resultCode: 0
echo $partial->status->value . ' ' . $refund->status->value . ' ' . $reversal->status->value . PHP_EOL;
