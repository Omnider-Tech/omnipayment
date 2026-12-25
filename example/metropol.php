<?php

declare(strict_types=1);

/**
 * Metropol kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/metropol.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve METROPOL_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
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

$consumerId = getenv('METROPOL_CONSUMER_ID') ?: '';
$consumerName = getenv('METROPOL_CONSUMER_NAME') ?: '';
$refNo = getenv('METROPOL_REF_NO') ?: '';
$accessKey = getenv('METROPOL_ACCESS_KEY') ?: '';
$saltKey = getenv('METROPOL_SALT_KEY') ?: '';
$merchantCode = getenv('METROPOL_MERCHANT_CODE') ?: '';
$terminalCode = getenv('METROPOL_TERMINAL_CODE') ?: '';
$cardNo = getenv('METROPOL_CARD_NO') ?: '';
$otpCode = getenv('METROPOL_OTP_CODE') ?: '';
$runLive = getenv('METROPOL_RUN_EXAMPLES') === '1'
    && $consumerId !== ''
    && $consumerName !== ''
    && $refNo !== ''
    && $accessKey !== ''
    && $saltKey !== ''
    && $merchantCode !== ''
    && $terminalCode !== ''
    && $cardNo !== '';

$saleRef = getenv('METROPOL_SALE_REF') ?: ('sale-' . time());
$amount = 1025;

if (!$runLive) {
    echo "Örnekler example/metropol.php içindedir. Canlı istek için kimlik bilgileri, kart numarası ve METROPOL_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::metropol([
    'consumer_id' => $consumerId,
    'consumer_name' => $consumerName,
    'ref_no' => $refNo,
    'access_key' => $accessKey,
    'salt_key' => $saltKey,
    'merchant_code' => $merchantCode,
    'terminal_code' => $terminalCode,
    'test_mode' => getenv('METROPOL_TEST_MODE') !== 'false',
    'timeout' => 30,
    'api_base_url' => getenv('METROPOL_API_BASE_URL') ?: null,
]);

// ---------------------------------------------------------------------------
// Cüzdan listesi, SendOtp → pending, SaleWithOtp ile tahsilat
// ---------------------------------------------------------------------------
$wallets = $client->usableWallets($cardNo);
// Wallets: [ [WalletId: 7, ProductId: 1, WalletName: MARKET, ProductName: RESTO] ]
echo count($wallets['Wallets'] ?? []) . PHP_EOL;

$sale = $client->pay(new PaymentRequest(
    amount: $amount,
    currency: 'TRY',
    order: new Order($saleRef),
    paymentCode: $cardNo,
));
// PaymentResponse örneği:
// success: true
// status: pending
// raw.otpRequired: true
// raw.otpRefCode: otp-ref-1
echo $sale->status->value . PHP_EOL;

if ($otpCode === '') {
    echo "OTP için METROPOL_OTP_CODE gerekir.\n";
    return;
}

// OTP gelmezse satış kapanmadan önce yeniden kod istenebilir.
// $resent = $client->resendOtp(new ResendOtpRequest(
//     referenceTransactionId: $saleRef,
//     amount: $amount,
//     paymentCode: $cardNo,
// ));
// echo $resent->raw['otpRefCode'] ?? '';

$otp = $client->verifyOtp(new VerifyOtpRequest(
    referenceTransactionId: $saleRef,
    amount: $amount,
    otpCode: $otpCode,
    otpRefCode: (string) ($sale->raw['otpRefCode'] ?? ''),
    paymentCode: $cardNo,
    productId: isset($sale->raw['productId']) ? (int) $sale->raw['productId'] : null,
    walletId: isset($sale->raw['walletId']) ? (int) $sale->raw['walletId'] : null,
));
// OtpResponse örneği:
// success: true
// raw.status: paid
// raw.transactionId: 555001
echo $otp->success ? "paid\n" : "otp-fail\n";

$transactionId = (string) ($otp->raw['transactionId'] ?? '');
$query = $client->query(new QueryRequest(transactionId: $transactionId));
// QueryResponse örneği:
// success: true
// status: paid
echo ($query->status ?? '') . PHP_EOL;

// ---------------------------------------------------------------------------
// İade, kısmi iade, aynı gün iptal
// ---------------------------------------------------------------------------
$refund = $client->refund(new RefundRequest(
    referenceTransactionId: $saleRef,
    transactionId: $transactionId,
));
// RefundResponse örneği:
// success: true
// status: refunded
echo $refund->status->value . PHP_EOL;

// Kısmi iade ayrı bir satışta denenir.
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $saleRef,
//     amount: 500,
//     transactionId: $transactionId,
// ));

// Aynı gün tam iptal ayrı bir satışta denenir.
// $cancel = $client->cancel(new CancelRequest(
//     referenceTransactionId: $saleRef,
//     transactionId: $transactionId,
// ));
