<?php

declare(strict_types=1);

/**
 * Akbank kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/akbank.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve AKBANK_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 *
 * Tek tahsilat için createPaymentForm() veya pay() kullanın; ikisini aynı
 * order.id ile art arda çağırmayın. orderId benzersiz olmalıdır.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Akbank\AkbankCurrency;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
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

$merchantSafeId = getenv('AKBANK_MERCHANT_SAFE_ID') ?: '';
$terminalSafeId = getenv('AKBANK_TERMINAL_SAFE_ID') ?: '';
$secretKey = getenv('AKBANK_SECRET_KEY') ?: '';
$runLive = getenv('AKBANK_RUN_EXAMPLES') === '1'
    && $merchantSafeId !== ''
    && $terminalSafeId !== ''
    && $secretKey !== '';

$successUrl = getenv('AKBANK_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('AKBANK_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;

if (!$runLive) {
    echo "Örnekler example/akbank.php içindedir. Canlı istek için kimlik bilgileri ve AKBANK_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_safe_id' => $merchantSafeId,
    'terminal_safe_id' => $terminalSafeId,
    'secret_key' => $secretKey,
    'test_mode' => getenv('AKBANK_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];

$subMerchantId = getenv('AKBANK_SUB_MERCHANT_ID') ?: '';
if ($subMerchantId !== '') {
    $config['sub_merchant_id'] = $subMerchantId;
}

$paymentUrl = getenv('AKBANK_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('AKBANK_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::akbank($config);

// ---------------------------------------------------------------------------
// 3D Pay Hosting: kart Akbank sayfasında alınır
// orderId saklanır; iade / iptal / sorgu bununla yapılır
// ---------------------------------------------------------------------------
$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: AkbankCurrency::Try->value,
    customerEmail: 'ali@ornek.com',
));
// Dövizli POS: currency: AkbankCurrency::Usd->value  → currencyCode 840
// EUR 978, GBP 826, JPY 392. TL, TRY ile aynıdır.
// PaymentFormResponse örneği:
// action: https://virtualpospaymentgatewaypre.akbank.com/payhosting
// orderId: SIP-10045
// amount: 14990
// fields.paymentModel: 3D_PAY_HOSTING
// fields.amount: 149.90
// html: <form method="post" action="...payhosting">...</form>
echo $form->html;

// Alternatif: pay() aynı formu raw içinde döner. Ayrı bir sipariş no kullanın.
// $pending = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
//     installment: 1,
// ));
// PaymentResponse örneği:
// success: true
// status: pending
// orderId: SIP-10046
// raw.html: <form method="post" action="...payhosting">...</form>
// echo $pending->raw['html'];

if ($_GET !== [] || $_POST !== []) {
    $payload = $_POST !== [] ? $_POST : $_GET;
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $payload,
        orderId: $orderId,
        amount: $amount,
    ));
    // PaymentResponse örneği:
    // success: true
    // status: paid
    // transactionId: 411024360239
    // authCode: 306460
    echo $paid->status->value . PHP_EOL;
} else {
    // Tarayıcı dönmezse boş payload ile 1010 dökümüne düşülür.
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: [],
        orderId: $orderId,
        amount: $amount,
    ));
    // Kayıt yoksa: success=false, status=pending
    echo $paid->status->value . PHP_EOL;
}

// Sorgu. 1010 hareket dökümüdür; başarılı 3000 satışı paid sayılır.
$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
// QueryResponse örneği:
// success: true
// pending: false
// status: paid
// transactions: [
//   [orderId: SIP-10045, txnCode: 3000, amount: 14990, remainingAmount: 14990, rrn: 411024360239]
// ]
echo ($query->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

// Gün sonundan önce iptal. referenceTransactionId = orderId.
$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: $orderId,
));
// CancelResponse örneği:
// success: true
// status: cancelled
// rrn: 411024360239
echo $cancel->status->value . PHP_EOL;

// İptal penceresi kapandıysa ayrı bir satışta iade denenir.
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $orderId,
//     amount: 5000,
//     orderId: $orderId,
// ));
// PartialRefundResponse örneği:
// success: true
// status: refunded
//
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     orderId: $orderId,
// ));
// amount yoksa 1010 dökümünden kalan tutar hesaplanır.
