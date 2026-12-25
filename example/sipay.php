<?php

declare(strict_types=1);

/**
 * Sipay kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/sipay.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve SIPAY_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Sipay\SipayCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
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

$appId = getenv('SIPAY_APP_ID') ?: '';
$appSecret = getenv('SIPAY_APP_SECRET') ?: '';
$merchantKey = getenv('SIPAY_MERCHANT_KEY') ?: '';
$runLive = getenv('SIPAY_RUN_EXAMPLES') === '1'
    && $appId !== ''
    && $appSecret !== ''
    && $merchantKey !== '';

$successUrl = getenv('SIPAY_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('SIPAY_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'INV-10045';
$amount = 10000;
$card = new Card('4508034508034509', '12', '2030', '000', 'John Doe');

if (!$runLive) {
    echo "Örnekler example/sipay.php içindedir. Canlı istek için kimlik bilgileri ve SIPAY_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::sipay([
    'app_id' => $appId,
    'app_secret' => $appSecret,
    'merchant_key' => $merchantKey,
    'test_mode' => getenv('SIPAY_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'api_base_url' => getenv('SIPAY_API_BASE_URL') ?: null,
    'allow_non_secure' => getenv('SIPAY_ALLOW_NON_SECURE') === '1',
    'payment_completed_by' => getenv('SIPAY_PAYMENT_COMPLETED_BY') ?: 'app',
]);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: SipayCurrency::TRY->value,
));
// PaymentFormResponse örneği:
// action: https://provisioning.sipay.com.tr/ccpayment/makepayment/VP...
echo $form->action . PHP_EOL;

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId . '-3D'),
    clientIp: '127.0.0.1',
));
// ThreeDFormResponse örneği:
// enrolled: true
// html: 3DS form
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    order: new Order($orderId . '-PAY'),
    currency: SipayCurrency::TRY->value,
));
// PaymentResponse örneği:
// success: true
// status: pending
echo $pending->status->value . PHP_EOL;

if (isset($_POST['hash_key'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $orderId . '-3D',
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
// QueryResponse örneği:
// success: true
// status: paid
echo ($query->status ?? '') . PHP_EOL;

$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 1,
    currency: SipayCurrency::TRY->value,
));
echo ($installments->success ? 'installments-ok' : 'installments-fail') . PHP_EOL;

// Non3D için SIPAY_ALLOW_NON_SECURE=1 gerekir.
// $paid = $client->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '-2D'),
//     clientIp: '127.0.0.1',
// ));

// İade, kısmi iade ve iptal tamamlanmış satışta denenir.
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     amount: $amount,
//     orderId: $orderId,
// ));
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $orderId,
//     amount: 2500,
//     orderId: $orderId,
// ));
// $cancel = $client->cancel(new CancelRequest(
//     referenceTransactionId: $orderId . '-CANCEL',
// ));

// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '-PRE'),
//     clientIp: '127.0.0.1',
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: $orderId . '-PRE',
//     amount: $amount,
// ));
