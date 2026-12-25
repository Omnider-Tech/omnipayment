<?php

declare(strict_types=1);

/**
 * İş Bankası PayFlex kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/isbank_payflex.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve ISBANK_PAYFLEX_RUN_EXAMPLES=1 varken gider.
 * İş Bankası NestPay hesabı example/isbank_nestpay.php içindedir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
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

$merchantId = getenv('ISBANK_PAYFLEX_MERCHANT_ID') ?: '';
$password = getenv('ISBANK_PAYFLEX_PASSWORD') ?: '';
$terminalNo = getenv('ISBANK_PAYFLEX_TERMINAL_NO') ?: '';
$runLive = getenv('ISBANK_PAYFLEX_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $password !== ''
    && $terminalNo !== '';

$card = new Card('5521010140829928', '12', '2029', '000', 'Test User');
$successUrl = getenv('ISBANK_PAYFLEX_SUCCESS_URL') ?: 'https://merchant.example/ok';
$failureUrl = getenv('ISBANK_PAYFLEX_FAILURE_URL') ?: 'https://merchant.example/fail';

if (!$runLive) {
    echo "Örnekler example/isbank_payflex.php içindedir. Canlı istek için kimlik bilgileri ve ISBANK_PAYFLEX_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'password' => $password,
    'terminal_no' => $terminalNo,
    'test_mode' => getenv('ISBANK_PAYFLEX_TEST_MODE') !== 'false',
];
$enrollmentUrl = getenv('ISBANK_PAYFLEX_ENROLLMENT_URL') ?: '';
$vposUrl = getenv('ISBANK_PAYFLEX_VPOS_URL') ?: '';
$searchUrl = getenv('ISBANK_PAYFLEX_SEARCH_URL') ?: '';
if ($enrollmentUrl !== '') {
    $config['enrollment_url'] = $enrollmentUrl;
}
if ($vposUrl !== '') {
    $config['vpos_url'] = $vposUrl;
}
if ($searchUrl !== '') {
    $config['search_url'] = $searchUrl;
}

$client = PaymentClient::isbankPayflex($config);
$nonSecure = PaymentClient::isbankPayflex($config + ['allow_non_secure' => true]);

$form = $client->createThreeDForm(new ThreeDFormRequest(
    amount: 1050,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $failureUrl,
    order: new Order('order-1001'),
    clientIp: '1.1.1.1',
    currency: PayFlexCurrency::Try->value,
));
echo $form->html;

if ($_POST !== []) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $form->verifyEnrollmentRequestId,
        amount: 1050,
        currency: PayFlexCurrency::Try->value,
    ));

    $payment = $client->pay(new PaymentRequest(
        amount: 1050,
        currency: PayFlexCurrency::Try->value,
        card: $card,
        order: new Order('order-1001'),
        clientIp: '1.1.1.1',
        eci: $verified->eci,
        cavv: $verified->cavv,
        mpiTransactionId: $verified->mpiTransactionId,
    ));
    echo $payment->transactionId . PHP_EOL;
}

$sale = $nonSecure->pay(new PaymentRequest(
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    order: new Order('order-1002'),
    clientIp: '1.1.1.1',
));
echo $sale->transactionId . PHP_EOL;

$query = $client->query(new QueryRequest(transactionId: $sale->transactionId, orderId: 'order-1002'));
echo (string) $query->resultCode . PHP_EOL;

$preAuth = $nonSecure->preAuth(new PreAuthRequest(
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    order: new Order('order-1003'),
    clientIp: '1.1.1.1',
));
$capture = $client->capture(new CaptureRequest(
    referenceTransactionId: $preAuth->transactionId,
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
));
echo $capture->transactionId . PHP_EOL;

$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $sale->transactionId,
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
));
echo $refund->transactionId . PHP_EOL;

$partial = $client->partialRefund(new PartialRefundRequest(
    referenceTransactionId: $sale->transactionId,
    amount: 500,
    currency: PayFlexCurrency::Try->value,
));
echo $partial->transactionId . PHP_EOL;

$cancel = $client->cancel(new CancelRequest(referenceTransactionId: $sale->transactionId));
echo $cancel->transactionId . PHP_EOL;

$reversal = $client->reversal(new ReversalRequest(
    referenceTransactionId: $sale->transactionId,
    clientIp: '1.1.1.1',
));
echo $reversal->transactionId . PHP_EOL;

$recurring = $nonSecure->createRecurring(new RecurringRequest(
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    order: new Order('order-1004'),
    clientIp: '1.1.1.1',
    frequency: 1,
    frequencyType: 'Month',
    installmentCount: 12,
    triggerDate: '20270125',
));
echo $recurring->transactionId . PHP_EOL;
