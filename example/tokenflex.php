<?php

declare(strict_types=1);

/**
 * TokenFlex kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/tokenflex.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve TOKENFLEX_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 *
 * ReferenceId sayısal ve üye işyeri bazında benzersiz olmalıdır.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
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

$merchantNo = getenv('TOKENFLEX_MERCHANT_NO') ?: '';
$terminalNo = getenv('TOKENFLEX_TERMINAL_NO') ?: '';
$username = getenv('TOKENFLEX_OAS_USERNAME') ?: '';
$password = getenv('TOKENFLEX_OAS_PASSWORD') ?: '';
$oisUsername = getenv('TOKENFLEX_OIS_USERNAME') ?: '';
$oisPassword = getenv('TOKENFLEX_OIS_PASSWORD') ?: '';
$paymentCode = getenv('TOKENFLEX_PAYMENT_CODE') ?: '';
$otpCode = getenv('TOKENFLEX_OTP_CODE') ?: '';
$runLive = getenv('TOKENFLEX_RUN_EXAMPLES') === '1'
    && $merchantNo !== ''
    && $terminalNo !== ''
    && $username !== ''
    && $password !== ''
    && $oisUsername !== ''
    && $oisPassword !== ''
    && $paymentCode !== '';

$referenceId = getenv('TOKENFLEX_REFERENCE_ID') ?: (string) time();
$amount = 1025;

if (!$runLive) {
    echo "Örnekler example/tokenflex.php içindedir. Canlı istek için kimlik bilgileri, ödeme kodu ve TOKENFLEX_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::tokenflex([
    'merchant_no' => $merchantNo,
    'terminal_no' => $terminalNo,
    'username' => $username,
    'password' => $password,
    'ois_username' => $oisUsername,
    'ois_password' => $oisPassword,
    'service_id' => 7000,
    'test_mode' => getenv('TOKENFLEX_TEST_MODE') !== 'false',
    'timeout' => 45,
    'ois_timeout' => 120,
    'oas_base_url' => getenv('TOKENFLEX_OAS_BASE_URL') ?: null,
    'ois_base_url' => getenv('TOKENFLEX_OIS_BASE_URL') ?: null,
]);

// ---------------------------------------------------------------------------
// Sales → pending. OTP gerekiyorsa verifyOtp, ardından Confirm.
// ---------------------------------------------------------------------------
$sale = $client->pay(new PaymentRequest(
    amount: $amount,
    currency: 'TRY',
    order: new Order($referenceId),
    paymentCode: $paymentCode,
));
// PaymentResponse örneği:
// success: true
// status: pending
// orderId: 20260820001
// raw.otpRequired: true
echo $sale->status->value . PHP_EOL;

if (!empty($sale->raw['otpRequired'])) {
    if ($otpCode === '') {
        echo "OTP için TOKENFLEX_OTP_CODE gerekir.\n";
        return;
    }

    $otp = $client->verifyOtp(new VerifyOtpRequest(
        referenceTransactionId: $referenceId,
        amount: $amount,
        otpCode: $otpCode,
    ));
    // OtpResponse örneği:
    // success: true
    // resultCode: 1
    echo $otp->success ? "otp-ok\n" : "otp-fail\n";
}

$paid = $client->capture(new CaptureRequest(
    referenceTransactionId: $referenceId,
    amount: $amount,
));
// CaptureResponse örneği:
// success: true
// status: paid
echo $paid->status->value . PHP_EOL;

$query = $client->query(new QueryRequest(orderId: $referenceId));
// QueryResponse örneği:
// success: true
// pending: false
// status: paid
echo ($query->status ?? '') . PHP_EOL;

// ---------------------------------------------------------------------------
// Confirm sonrası iade. Kısmi iade OIS harcama itirazıdır; işlem başına tek hak vardır.
// ---------------------------------------------------------------------------
$refund = $client->refund(new RefundRequest($referenceId));
// RefundResponse örneği:
// success: true
// status: refunded
echo $refund->status->value . PHP_EOL;

// Kısmi iade ayrı bir onaylı satışta denenir; bir işlem için tek itiraz hakkı vardır.
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $referenceId,
//     amount: 500,
// ));
// PartialRefundResponse örneği:
// success: true
// status: refunded

// Confirm öncesi iptal ayrı bir satışta denenir:
// $resent = $client->resendOtp(new ResendOtpRequest($referenceId));
// $cancel = $client->cancel(new CancelRequest($referenceId));
// CancelResponse örneği:
// success: true
// status: cancelled

// ---------------------------------------------------------------------------
// Mutabakat, gün sonu, raporlama, sağlık
// ---------------------------------------------------------------------------
$openBatch = $client->openBatch();
// OpenBatchResponse örneği:
// success: true
// batchNo: 10
// totalCount: 2
echo ($openBatch->batchNo ?? '') . PHP_EOL;

if ($openBatch->batchNo !== null) {
    $batchSummary = $client->batchSummary((int) $openBatch->batchNo);
    // Data[0].TransactionCount, Data[0].BatchTotal (kuruş)
    echo json_encode($batchSummary['Data'] ?? [], JSON_UNESCAPED_UNICODE) . PHP_EOL;

    $batchTransactions = $client->batchTransactions((int) $openBatch->batchNo);
    echo count($batchTransactions['Data'] ?? []) . PHP_EOL;

    // Gün sonu normalde TokenFlex tarafından 06:00'da alınır.
    // $eod = $client->eod((int) $openBatch->batchNo);
    // ['Status' => 1, 'Data' => null]
}

$settlement = $client->settlement(new SettlementRequest('2026-08-20', '2026-08-20'));
// SettlementResponse örneği:
// success: true
// totalCount: 2
// totals: [SettlementTotal { type: sale, count: 2, amount: 2050, currency: TRY }]
echo $settlement->totalCount . PHP_EOL;

$detail = $client->settlementDetail(new SettlementDetailRequest('2026-08-20', '2026-08-20'));
// SettlementDetailResponse örneği:
// totalItemCount: 2
// transactions[0].ReferenceId: 20260820001
echo $detail->totalItemCount . PHP_EOL;

$byDate = $client->transactionsByDate('2026-08-20');
echo count($byDate['Data'] ?? []) . PHP_EOL;

$range = $client->allTransactionsByDateRange('2026-08-01', '2026-08-20');
echo count($range['Data'] ?? []) . PHP_EOL;

$nonApp = $client->nonApplicationTransactions('2026-08-20', '2026-08-21', (int) $merchantNo);
echo count($nonApp['Data'] ?? []) . PHP_EOL;

$health = $client->healthCheck();
// ['oas' => ..., 'ois' => ...]
echo json_encode($health, JSON_UNESCAPED_UNICODE) . PHP_EOL;
