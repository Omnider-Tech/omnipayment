<?php

declare(strict_types=1);

/**
 * Paycell kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/paycell.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve PAYCELL_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Paycell\PaycellCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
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

$applicationName = getenv('PAYCELL_APPLICATION_NAME') ?: '';
$applicationPwd = getenv('PAYCELL_APPLICATION_PWD') ?: '';
$secureCode = getenv('PAYCELL_SECURE_CODE') ?: '';
$merchantCode = getenv('PAYCELL_MERCHANT_CODE') ?: '';
$msisdn = getenv('PAYCELL_MSISDN') ?: '';
$runLive = getenv('PAYCELL_RUN_EXAMPLES') === '1'
    && $applicationName !== ''
    && $applicationPwd !== ''
    && $secureCode !== ''
    && $merchantCode !== ''
    && $msisdn !== '';

$successUrl = getenv('PAYCELL_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('PAYCELL_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP10045';
$amount = 14990;
$card = new Card('5578293000121055', '11', '40', '238', 'TEST USER');

if (!$runLive) {
    echo "Örnekler example/paycell.php içindedir. Canlı istek için kimlik bilgileri ve PAYCELL_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'application_name' => $applicationName,
    'application_pwd' => $applicationPwd,
    'secure_code' => $secureCode,
    'merchant_code' => $merchantCode,
    'msisdn' => $msisdn,
    'test_mode' => getenv('PAYCELL_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'client_ip' => getenv('PAYCELL_CLIENT_IP') ?: '127.0.0.1',
];
if (getenv('PAYCELL_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}

$client = PaymentClient::paycell($config);

$token = $client->tokenize(new TokenizeRequest($msisdn, $card));
// TokenizeResponse örneği:
// panCode: kart token
echo $token->panCode . PHP_EOL;

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId),
    currency: PaycellCurrency::Try->value,
));
// ThreeDFormResponse örneği:
// acsUrl: https://omccstb.turkcell.com.tr/paymentmanagement/rest/threeDSecure
// verifyEnrollmentRequestId: threeDSessionId
// md: cardToken
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . 'PAY'),
    currency: PaycellCurrency::Try->value,
));
// PaymentResponse örneği:
// success: true
// status: pending
echo $pending->status->value . PHP_EOL;

if (isset($_POST['threeDSessionId'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST + [
            'orderId' => $orderId,
            'cardToken' => (string) $threeD->md,
            'threeDSessionId' => $threeD->verifyEnrollmentRequestId,
        ],
        verifyEnrollmentRequestId: $threeD->verifyEnrollmentRequestId,
        amount: $amount,
    ));
    echo ($verified->success ? 'verify-ok' : 'verify-fail') . PHP_EOL;
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
echo ($query->status ?? '') . PHP_EOL;

// Non3D için PAYCELL_ALLOW_NON_SECURE=1 gerekir.
// $paid = $client->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '2D'),
// ));

// İade, iptal ve kapama tamamlanmış satışta denenir.
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     amount: $amount,
// ));
// $cancel = $client->cancel(new CancelRequest(referenceTransactionId: $orderId));
// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . 'PRE'),
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: $orderId . 'PRE',
//     amount: $amount,
// ));
