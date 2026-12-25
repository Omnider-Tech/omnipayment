<?php

declare(strict_types=1);

/**
 * Kuveyt Türk kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/kuveyt.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve KUVEYT_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Kuveyt\KuveytCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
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

$merchantId = getenv('KUVEYT_MERCHANT_ID') ?: '';
$customerId = getenv('KUVEYT_CUSTOMER_ID') ?: '';
$username = getenv('KUVEYT_USERNAME') ?: '';
$password = getenv('KUVEYT_PASSWORD') ?: '';
$runLive = getenv('KUVEYT_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $customerId !== ''
    && $username !== ''
    && $password !== '';

$successUrl = getenv('KUVEYT_SUCCESS_URL') ?: 'https://merchant.example/ok';
$failureUrl = getenv('KUVEYT_FAILURE_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('5188961939192544', '06', '2025', '929', 'Test User');

if (!$runLive) {
    echo "Örnekler example/kuveyt.php içindedir. Canlı istek için kimlik bilgileri ve KUVEYT_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'customer_id' => $customerId,
    'username' => $username,
    'password' => $password,
    'test_mode' => getenv('KUVEYT_TEST_MODE') !== 'false',
];
$paymentUrl = getenv('KUVEYT_PAYMENT_URL') ?: '';
$queryUrl = getenv('KUVEYT_QUERY_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($queryUrl !== '') {
    $config['query_url'] = $queryUrl;
}

$client = PaymentClient::kuveyt($config);

$form = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $failureUrl,
    order: new Order($orderId),
    currency: KuveytCurrency::Try->value,
));
// Dövizli POS: currency: KuveytCurrency::Usd->value  → CurrencyCode 0840
echo $form->html;

if ($_POST !== []) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $orderId,
        amount: $amount,
    ));
    echo ($verified->success ? 'authenticated' : 'failed') . PHP_EOL;

    if ($verified->success && $verified->mpiTransactionId !== null) {
        $paid = $client->pay(new PaymentRequest(
            amount: $amount,
            order: new Order($orderId),
            mpiTransactionId: $verified->mpiTransactionId,
        ));
        echo $paid->status->value . PHP_EOL;
    }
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

// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     orderId: $orderId,
// ));

// Kısmi iade ayrı bir satışta denenir.
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $orderId,
//     amount: 5000,
//     orderId: $orderId,
// ));

// Non-secure satış allow_non_secure ister.
// $nonSecure = PaymentClient::kuveyt($config + ['allow_non_secure' => true]);
// $sale = $nonSecure->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10046'),
// ));
