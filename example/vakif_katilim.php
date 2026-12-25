<?php

declare(strict_types=1);

/**
 * Vakıf Katılım kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/vakif_katilim.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve VAKIF_KATILIM_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\VakifKatilim\VakifKatilimCurrency;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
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

$merchantId = getenv('VAKIF_KATILIM_MERCHANT_ID') ?: '';
$customerId = getenv('VAKIF_KATILIM_CUSTOMER_ID') ?: '';
$username = getenv('VAKIF_KATILIM_USERNAME') ?: '';
$password = getenv('VAKIF_KATILIM_PASSWORD') ?: '';
$runLive = getenv('VAKIF_KATILIM_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $customerId !== ''
    && $username !== ''
    && $password !== '';

$successUrl = getenv('VAKIF_KATILIM_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('VAKIF_KATILIM_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/vakif_katilim.php içindedir. Canlı istek için kimlik bilgileri ve VAKIF_KATILIM_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'customer_id' => $customerId,
    'username' => $username,
    'password' => $password,
    'test_mode' => getenv('VAKIF_KATILIM_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
$paymentUrl = getenv('VAKIF_KATILIM_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('VAKIF_KATILIM_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::vakifKatilim($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: VakifKatilimCurrency::Try->value,
));
// Dövizli POS: currency: VakifKatilimCurrency::Usd->value  → FECCurrencyCode 0840
// RUB: currency: VakifKatilimCurrency::Rub->value  → FECCurrencyCode 0810
echo $form->html;

$payload = $_POST !== [] ? $_POST : $_GET;
$paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
    payload: $payload,
    orderId: $orderId,
    amount: $amount,
));
echo $paid->status->value . PHP_EOL;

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
