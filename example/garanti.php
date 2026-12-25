<?php

declare(strict_types=1);

/**
 * Garanti BBVA kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/garanti.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve GARANTI_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Garanti\GarantiCurrency;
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

$merchantId = getenv('GARANTI_MERCHANT_ID') ?: '';
$terminalId = getenv('GARANTI_TERMINAL_ID') ?: '';
$password = getenv('GARANTI_PASSWORD') ?: '';
$refundPassword = getenv('GARANTI_REFUND_PASSWORD') ?: '';
$storeKey = getenv('GARANTI_STORE_KEY') ?: '';
$runLive = getenv('GARANTI_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $terminalId !== ''
    && $password !== ''
    && $storeKey !== '';

$successUrl = getenv('GARANTI_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('GARANTI_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/garanti.php içindedir. Canlı istek için kimlik bilgileri ve GARANTI_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'terminal_id' => $terminalId,
    'password' => $password,
    'store_key' => $storeKey,
    'test_mode' => getenv('GARANTI_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
if ($refundPassword !== '') {
    $config['refund_password'] = $refundPassword;
}

$paymentUrl = getenv('GARANTI_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('GARANTI_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}
$secureType = getenv('GARANTI_SECURE_TYPE') ?: '';
if ($secureType !== '') {
    $config['secure_type'] = $secureType;
}
if (getenv('GARANTI_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}
$subMerchantId = getenv('GARANTI_SUB_MERCHANT_ID') ?: '';
if ($subMerchantId !== '') {
    $config['sub_merchant_id'] = $subMerchantId;
}

$client = PaymentClient::garanti($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: GarantiCurrency::Try->value,
));
// Dövizli POS: currency: GarantiCurrency::Usd->value  → txncurrencycode 840
// RUB: currency: GarantiCurrency::Rub->value  → txncurrencycode 810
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

$card = new Card('4282209004348015', '08', '27', '123');
// Klasik 3D: createThreeDForm() kart ister. secure_type=3D_PAY ise 3D Pay formu üretilir.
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
// ));

// $history = $client->queryDetailed(new QueryDetailedRequest(orderId: $orderId));
// $bin = $client->queryBin('428220');
// $recurring = $client->createRecurring(new RecurringRequest(
//     amount: $amount,
//     card: $card,
//     frequencyType: 'M',
//     frequency: 1,
//     installmentCount: 3,
//     triggerDate: '2026-12-25',
//     order: new Order($orderId . '-REC'),
// ));
// $recurringQuery = $client->queryRecurring(new RecurringQueryRequest(batchOrderId: $orderId . '-REC'));
// $recurringCancel = $client->updateRecurring(new RecurringUpdateRequest(
//     batchOrderId: $orderId . '-REC',
//     status: 'cancel',
// ));
