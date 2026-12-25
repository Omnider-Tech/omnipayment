<?php

declare(strict_types=1);

/**
 * Ziraat Katılım PayFor kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/ziraat_katilim_payfor.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve ZIRAAT_KATILIM_PAYFOR_RUN_EXAMPLES=1 varken gider.
 * Ziraat Bankası NestPay hesabı example/ziraat_nestpay.php içindedir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\PayFor\PayForCurrency;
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

$merchantId = getenv('ZIRAAT_KATILIM_PAYFOR_MERCHANT_ID') ?: '';
$userCode = getenv('ZIRAAT_KATILIM_PAYFOR_USER_CODE') ?: '';
$userPass = getenv('ZIRAAT_KATILIM_PAYFOR_USER_PASS') ?: '';
$merchantPass = getenv('ZIRAAT_KATILIM_PAYFOR_MERCHANT_PASS') ?: '';
$runLive = getenv('ZIRAAT_KATILIM_PAYFOR_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $userCode !== ''
    && $merchantPass !== '';

$successUrl = getenv('ZIRAAT_KATILIM_PAYFOR_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('ZIRAAT_KATILIM_PAYFOR_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/ziraat_katilim_payfor.php içindedir. Canlı istek için kimlik bilgileri ve ZIRAAT_KATILIM_PAYFOR_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'user_code' => $userCode,
    'merchant_pass' => $merchantPass,
    'test_mode' => getenv('ZIRAAT_KATILIM_PAYFOR_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
if ($userPass !== '') {
    $config['user_pass'] = $userPass;
}

$paymentUrl = getenv('ZIRAAT_KATILIM_PAYFOR_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('ZIRAAT_KATILIM_PAYFOR_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}
$secureType = getenv('ZIRAAT_KATILIM_PAYFOR_SECURE_TYPE') ?: '';
if ($secureType !== '') {
    $config['secure_type'] = $secureType;
}
if (getenv('ZIRAAT_KATILIM_PAYFOR_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}

$client = PaymentClient::ziraatKatilimPayfor($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: PayForCurrency::Try->value,
));
// Dövizli POS: currency: PayForCurrency::Usd->value  → Currency 840
// EUR 978, GBP 826, JPY 392, RUB 643. TL, TRY ile aynıdır.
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

if ($userPass === '') {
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

$card = new Card('4155650100416111', '01', '28', '123');
// Klasik 3D: createThreeDForm() kart ister. secure_type=3DPay ise 3D Pay formu üretilir.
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
