<?php

declare(strict_types=1);

/**
 * Ticket kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/ticket.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve TICKET_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 *
 * Tek tahsilat için createPaymentForm() veya pay() kullanın; ikisini aynı
 * order.id ile art arda çağırmayın. Start Id ve order.id Inquiry için saklanır.
 * Tarayıcı dönüşünden sonra TICKET_SALE_REF ve TICKET_SALE_ID ile teyit edilir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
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

$merchantNo = getenv('TICKET_MERCHANT_NO') ?: '';
$terminalNo = getenv('TICKET_TERMINAL_NO') ?: '';
$password = getenv('TICKET_PASSWORD') ?: '';
$hashKey = getenv('TICKET_HASH_KEY') ?: '';
$runLive = getenv('TICKET_RUN_EXAMPLES') === '1'
    && $merchantNo !== ''
    && $terminalNo !== ''
    && $password !== ''
    && $hashKey !== '';

$successUrl = getenv('TICKET_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('TICKET_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = getenv('TICKET_SALE_REF') ?: ('1' . date('His') . '001');
$saleId = getenv('TICKET_SALE_ID') ?: '';
$amount = 12345;
$callback = $_GET !== [] || $_POST !== [];

if (!$runLive) {
    echo "Örnekler example/ticket.php içindedir. Canlı istek için kimlik bilgileri ve TICKET_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_no' => $merchantNo,
    'terminal_no' => $terminalNo,
    'password' => $password,
    'hash_key' => $hashKey,
    'test_mode' => getenv('TICKET_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
$resultPostUrl = getenv('TICKET_RESULT_POST_URL') ?: '';
$apiBaseUrl = getenv('TICKET_API_BASE_URL') ?: '';
if ($resultPostUrl !== '') {
    $config['result_post_url'] = $resultPostUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::ticket($config);

if (!$callback) {
    // ---------------------------------------------------------------------------
    // Edenred formu: kart Ticket sayfasında alınır. Start Id saklanır.
    // ---------------------------------------------------------------------------
    $form = $client->createPaymentForm(new PaymentFormRequest(
        amount: $amount,
        order: new Order($orderId),
        successUrl: $successUrl,
        errorUrl: $errorUrl,
    ));
    // PaymentFormResponse örneği:
    // action: https://virtualpos.edenred.com.tr/...
    // orderId: 1173045001
    // amount: 12345
    // fields.Id: sale-1
    // html: <script>location.href="https://virtualpos.edenred.com.tr/...";</script>
    $saleId = (string) ($form->fields['Id'] ?? '');
    echo $form->html;
} elseif ($saleId === '') {
    echo "Dönüş teyidi için TICKET_SALE_REF ve TICKET_SALE_ID gerekir.\n";
    return;
}

// Alternatif: pay() aynı yönlendirmeyi raw içinde döner. Ayrı bir sipariş no kullanın.
// $pending = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order($orderId . '2'),
// ));
// PaymentResponse örneği:
// success: true
// status: pending
// transactionId: sale-1
// orderId: 1173045002
// raw.Id: sale-1
// raw.html: <script>location.href="https://virtualpos.edenred.com.tr/...";</script>
// echo $pending->raw['html'];

if ($callback && $saleId !== '') {
    $payload = $_POST !== [] ? $_POST : $_GET;
    $verified = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $payload,
        orderId: $orderId,
        amount: $amount,
        requestId: $saleId,
    ));
    // PaymentResponse örneği:
    // success: true
    // status: paid
    // transactionId: sale-1
    echo ($verified->success ? 'verify-ok' : 'verify-fail') . PHP_EOL;

    $query = $client->query(new QueryRequest(
        transactionId: $saleId,
        orderId: $orderId,
        amount: $amount,
    ));
    // QueryResponse örneği:
    // success: true
    // status: paid
    echo ($query->status ?? '') . PHP_EOL;
}
