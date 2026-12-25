<?php

declare(strict_types=1);

/**
 * Moka kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/moka.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve MOKA_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Moka\MokaCurrency;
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

$dealerCode = getenv('MOKA_DEALER_CODE') ?: '';
$username = getenv('MOKA_USERNAME') ?: '';
$password = getenv('MOKA_PASSWORD') ?: '';
$runLive = getenv('MOKA_RUN_EXAMPLES') === '1'
    && $dealerCode !== ''
    && $username !== ''
    && $password !== '';

$successUrl = getenv('MOKA_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('MOKA_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 2750;
$card = new Card('5127541122223332', '12', '2030', '000', 'Ali Yilmaz');
$clientIp = getenv('MOKA_CLIENT_IP') ?: '195.155.96.234';

if (!$runLive) {
    echo "Örnekler example/moka.php içindedir. Canlı istek için kimlik bilgileri ve MOKA_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::moka([
    'dealer_code' => $dealerCode,
    'username' => $username,
    'password' => $password,
    'test_mode' => getenv('MOKA_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'client_ip' => $clientIp,
    'allow_non_secure' => getenv('MOKA_ALLOW_NON_SECURE') === '1',
    'api_base_url' => getenv('MOKA_API_BASE_URL') ?: null,
    'webpos_base_url' => getenv('MOKA_WEBPOS_BASE_URL') ?: null,
]);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: MokaCurrency::TRY->value,
));
// PaymentFormResponse örneği:
// action: https://clientwebpos.refmokaunited.com/commonpaymentpage/...
// fields.CodeForHash: 9FDFBDFC-42C5-417E-AA93-E4D9D5312AAC
echo $form->action . PHP_EOL;
$codeForHash = (string) ($form->fields['CodeForHash'] ?? '');

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId . '-3D'),
    clientIp: $clientIp,
    currency: MokaCurrency::TRY->value,
));
// ThreeDFormResponse örneği:
// enrolled: true
// verifyEnrollmentRequestId: CodeForHash
// html: yönlendirme
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    order: new Order($orderId . '-PAY'),
    currency: MokaCurrency::TRY->value,
    clientIp: $clientIp,
));
// PaymentResponse örneği:
// success: true
// status: pending
echo $pending->status->value . PHP_EOL;

if (isset($_POST['hashValue'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $threeD->verifyEnrollmentRequestId,
        amount: $amount,
    ));
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
        requestId: $codeForHash,
    ));
    echo ($verified->success ? 'verify-ok' : 'verify-fail') . PHP_EOL;
    echo ($paid->success ? 'form-ok' : 'form-fail') . PHP_EOL;
    echo $client->webhookAcknowledgement();
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
// QueryResponse örneği:
// success: true
// status: paid
echo ($query->status ?? '') . PHP_EOL;

$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
echo ($detail->status ?? '') . PHP_EOL;
echo json_encode($client->queryBin('51275411'), JSON_UNESCAPED_UNICODE) . PHP_EOL;

$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 1,
    currency: MokaCurrency::TRY->value,
));
echo ($installments->success ? 'installments-ok' : 'installments-fail') . PHP_EOL;

// Non3D için MOKA_ALLOW_NON_SECURE=1 gerekir.
// $paid = $client->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '-2D'),
//     clientIp: $clientIp,
// ));

// İade, iptal ve kapama tamamlanmış satışta denenir.
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: 'ORDER-17131QQFG04026575',
//     amount: $amount,
//     orderId: $orderId,
// ));
// $cancel = $client->cancel(new CancelRequest(
//     referenceTransactionId: 'ORDER-17131QQFG04026575',
//     clientIp: $clientIp,
// ));
// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order($orderId . '-PRE'),
//     clientIp: $clientIp,
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: (string) $preAuth->transactionId,
//     amount: $amount,
//     clientIp: $clientIp,
// ));
