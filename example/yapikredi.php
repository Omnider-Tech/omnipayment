<?php

declare(strict_types=1);

/**
 * Yapı Kredi PosNet kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/yapikredi.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve YAPIKREDI_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\PosNet\PosNetCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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

$merchantId = getenv('YAPIKREDI_MERCHANT_ID') ?: '';
$terminalId = getenv('YAPIKREDI_TERMINAL_ID') ?: '';
$posnetId = getenv('YAPIKREDI_POSNET_ID') ?: '';
$encKey = getenv('YAPIKREDI_ENC_KEY') ?: '';
$runLive = getenv('YAPIKREDI_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $terminalId !== ''
    && $posnetId !== ''
    && $encKey !== '';

$successUrl = getenv('YAPIKREDI_SUCCESS_URL') ?: 'https://merchant.example/ok';
$orderId = 'SIP10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/yapikredi.php içindedir. Canlı istek için kimlik bilgileri ve YAPIKREDI_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'terminal_id' => $terminalId,
    'posnet_id' => $posnetId,
    'enc_key' => $encKey,
    'test_mode' => getenv('YAPIKREDI_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
];
if (getenv('YAPIKREDI_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}

$client = PaymentClient::yapikredi($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $successUrl,
    currency: PosNetCurrency::Try->value,
));
echo $form->html;

if ($_POST !== []) {
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
    echo $paid->status->value . PHP_EOL;
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
echo ($query->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

$cancel = $client->cancel(new CancelRequest(referenceTransactionId: $orderId));
echo $cancel->status->value . PHP_EOL;

$card = new Card('5400637500005263', '12', '30', '111');
// $threeD = $client->createThreeDForm(new ThreeDFormRequest(
//     amount: $amount,
//     card: $card,
//     successUrl: $successUrl,
//     failureUrl: $successUrl,
//     order: new Order($orderId),
// ));
// $verified = $client->verify(new VerifyRequest(
//     payload: $_POST,
//     verifyEnrollmentRequestId: $orderId,
//     amount: $amount,
// ));
// $preAuth = $client->preAuth(new PreAuthRequest(amount: $amount, card: $card, order: new Order('SIP10046')));
// $capture = $client->capture(new CaptureRequest(referenceTransactionId: 'SIP10046', amount: $amount));
// $refund = $client->refund(new RefundRequest(referenceTransactionId: $orderId));
// $partial = $client->partialRefund(new PartialRefundRequest(referenceTransactionId: $orderId, amount: 5000));
// $pending = $client->pay(new PaymentRequest(amount: $amount, order: new Order('SIP10047')));
