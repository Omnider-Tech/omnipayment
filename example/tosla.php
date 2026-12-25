<?php

declare(strict_types=1);

/**
 * Tosla kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/tosla.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve TOSLA_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Tosla\ToslaCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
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

$merchantId = getenv('TOSLA_MERCHANT_ID') ?: '';
$username = getenv('TOSLA_USERNAME') ?: '';
$password = getenv('TOSLA_PASSWORD') ?: '';
$runLive = getenv('TOSLA_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $username !== ''
    && $password !== '';

$successUrl = getenv('TOSLA_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('TOSLA_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('4022774022774026', '12', '2030', '000', 'John Doe');

if (!$runLive) {
    echo "Örnekler example/tosla.php içindedir. Canlı istek için kimlik bilgileri ve TOSLA_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::tosla([
    'merchant_id' => $merchantId,
    'username' => $username,
    'password' => $password,
    'test_mode' => getenv('TOSLA_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'api_base_url' => getenv('TOSLA_API_BASE_URL') ?: null,
]);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: ToslaCurrency::Try->value,
));

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId . '-3D'),
));

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    order: new Order($orderId . '-PAY'),
));

if (isset($_POST['Hash'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $orderId,
        amount: $amount,
    ));
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 3,
));
$refund = $client->refund(new RefundRequest(referenceTransactionId: $orderId, amount: $amount, orderId: $orderId));
$partial = $client->partialRefund(new PartialRefundRequest(referenceTransactionId: $orderId, amount: 1000, orderId: $orderId));
$cancel = $client->cancel(new CancelRequest(referenceTransactionId: $orderId . '-CANCEL'));
$preAuth = $client->preAuth(new PreAuthRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-PRE'),
));
$capture = $client->capture(new CaptureRequest(referenceTransactionId: $orderId . '-PRE', amount: $amount));

echo $form->orderId . PHP_EOL;
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;
echo $pending->status->value . PHP_EOL;
echo ($query->success ? 'query-ok' : 'query-fail') . PHP_EOL;
echo ($detail->status ?? '') . PHP_EOL;
echo ($installments->vftAmount ?? 0) . PHP_EOL;
echo ($refund->success ? 'refund-ok' : 'refund-fail') . PHP_EOL;
echo ($partial->success ? 'partial-ok' : 'partial-fail') . PHP_EOL;
echo ($cancel->success ? 'cancel-ok' : 'cancel-fail') . PHP_EOL;
echo ($preAuth->success ? 'preauth-ok' : 'preauth-fail') . PHP_EOL;
echo ($capture->success ? 'capture-ok' : 'capture-fail') . PHP_EOL;
