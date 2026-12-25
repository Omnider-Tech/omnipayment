<?php

declare(strict_types=1);

/**
 * Pluxee kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/pluxee.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve PLUXEE_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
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

$username = getenv('PLUXEE_USERNAME') ?: '';
$password = getenv('PLUXEE_PASSWORD') ?: '';
$merchantNo = getenv('PLUXEE_MERCHANT_NO') ?: '';
$terminalNo = getenv('PLUXEE_TERMINAL_NO') ?: '';
$paymentKey = getenv('PLUXEE_PAYMENT_KEY') ?: '';
$phone = getenv('PLUXEE_PHONE') ?: '';
$otpCode = getenv('PLUXEE_OTP_CODE') ?: '';
$runLive = getenv('PLUXEE_RUN_EXAMPLES') === '1'
    && $username !== ''
    && $password !== ''
    && $merchantNo !== ''
    && $terminalNo !== ''
    && $paymentKey !== ''
    && $phone !== ''
    && $otpCode !== '';

$saleRef = getenv('PLUXEE_SALE_REF') ?: ('sale-' . time());
$amount = 2500;

if (!$runLive) {
    echo "Örnekler example/pluxee.php içindedir. Canlı istek için kimlik bilgileri, GSM, OTP ve PLUXEE_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::pluxee([
    'username' => $username,
    'password' => $password,
    'merchant_no' => $merchantNo,
    'terminal_no' => $terminalNo,
    'payment_key' => $paymentKey,
    'test_mode' => getenv('PLUXEE_TEST_MODE') !== 'false',
    'timeout' => 30,
    'login_url' => getenv('PLUXEE_LOGIN_URL') ?: null,
    'payment_url' => getenv('PLUXEE_PAYMENT_URL') ?: null,
    'hmac_key' => getenv('PLUXEE_HMAC_KEY') ?: null,
]);

// ---------------------------------------------------------------------------
// GSM + mobil ödeme kodu ile satış
// ---------------------------------------------------------------------------
$sale = $client->pay(new PaymentRequest(
    amount: $amount,
    currency: 'TRY',
    order: new Order($saleRef),
    phone: $phone,
    otpCode: $otpCode,
));
// PaymentResponse örneği:
// success: true
// status: paid
// rrn: 000010401127
// raw.externalRrn: sale-1001
echo $sale->status->value . PHP_EOL;

$pluxeeRrn = (string) ($sale->rrn ?? '');

// ---------------------------------------------------------------------------
// İade, kısmi iade, teknik iptal
// ---------------------------------------------------------------------------
$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $pluxeeRrn,
    amount: $amount,
    transactionId: 'refund-' . $saleRef,
));
// RefundResponse örneği:
// success: true
// status: refunded
echo $refund->status->value . PHP_EOL;

// Kısmi iade ayrı bir satışta denenir.
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $pluxeeRrn,
//     amount: 1000,
// ));

// Teknik iptal aynı process içindeki son satış için denenir.
// $reversal = $client->reversal(new ReversalRequest(
//     referenceTransactionId: $saleRef,
// ));
