<?php

declare(strict_types=1);

/**
 * Paratika kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/paratika.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve PARATIKA_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Paratika\ParatikaCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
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

$merchant = getenv('PARATIKA_MERCHANT') ?: '';
$merchantUser = getenv('PARATIKA_MERCHANT_USER') ?: '';
$merchantPassword = getenv('PARATIKA_MERCHANT_PASSWORD') ?: '';
$runLive = getenv('PARATIKA_RUN_EXAMPLES') === '1'
    && $merchant !== ''
    && $merchantUser !== ''
    && $merchantPassword !== '';

$successUrl = getenv('PARATIKA_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('PARATIKA_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP10045';
$amount = 14990;
$card = new Card('4546711234567894', '12', '2026', '000', 'TEST USER');

if (!$runLive) {
    echo "Örnekler example/paratika.php içindedir. Canlı istek için kimlik bilgileri ve PARATIKA_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant' => $merchant,
    'merchant_user' => $merchantUser,
    'merchant_password' => $merchantPassword,
    'secret_key' => getenv('PARATIKA_SECRET_KEY') ?: '',
    'test_mode' => getenv('PARATIKA_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'payment_model' => getenv('PARATIKA_PAYMENT_MODEL') ?: '3d',
    'client_ip' => getenv('PARATIKA_CLIENT_IP') ?: '127.0.0.1',
];
if (getenv('PARATIKA_ALLOW_NON_SECURE') === '1') {
    $config['allow_non_secure'] = true;
}

$client = PaymentClient::paratika($config);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: ParatikaCurrency::Try->value,
));
// PaymentFormResponse örneği:
// action: https://entegrasyon.paratika.com.tr/payment/{sessionToken}
echo $form->action . PHP_EOL;

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId . '3D'),
    currency: ParatikaCurrency::Try->value,
));
// ThreeDFormResponse örneği:
// acsUrl: https://entegrasyon.paratika.com.tr/paratika/api/v2/post/auth3d/{sessionToken}
// verifyEnrollmentRequestId: SIP100453D
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    order: new Order($orderId . 'PAY'),
    currency: ParatikaCurrency::Try->value,
));
// PaymentResponse örneği:
// success: true
// status: pending
echo $pending->status->value . PHP_EOL;

if (isset($_POST['sdSha512'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $threeD->verifyEnrollmentRequestId,
        amount: $amount,
    ));
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
    echo ($verified->success ? 'verify-ok' : 'verify-fail') . PHP_EOL;
    echo ($paid->success ? 'form-ok' : 'form-fail') . PHP_EOL;
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
echo ($query->status ?? '') . PHP_EOL;

$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
echo ($detail->status ?? '') . PHP_EOL;
echo json_encode($client->queryBin('45467112'), JSON_UNESCAPED_UNICODE) . PHP_EOL;

$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 1,
    currency: ParatikaCurrency::Try->value,
));
echo ($installments->success ? 'installments-ok' : 'installments-fail') . PHP_EOL;

// Non3D için PARATIKA_ALLOW_NON_SECURE=1 gerekir.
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
