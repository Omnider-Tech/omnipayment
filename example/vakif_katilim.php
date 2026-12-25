<?php

declare(strict_types=1);

/**
 * Vakıf Katılım kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/vakif_katilim.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve VAKIF_KATILIM_RUN_EXAMPLES=1 varken gider.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\VakifKatilim\VakifKatilimCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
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

$merchantId = getenv('VAKIF_KATILIM_MERCHANT_ID') ?: '';
$customerId = getenv('VAKIF_KATILIM_CUSTOMER_ID') ?: '';
$username = getenv('VAKIF_KATILIM_USERNAME') ?: '';
$password = getenv('VAKIF_KATILIM_PASSWORD') ?: '';
$runLive = getenv('VAKIF_KATILIM_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $customerId !== ''
    && $username !== ''
    && $password !== '';

$successUrl = getenv('VAKIF_KATILIM_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('VAKIF_KATILIM_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('5188961939192544', '06', '2025', '929', 'Test User');

if (!$runLive) {
    echo "Örnekler example/vakif_katilim.php içindedir. Canlı istek için kimlik bilgileri ve VAKIF_KATILIM_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'merchant_id' => $merchantId,
    'customer_id' => $customerId,
    'username' => $username,
    'password' => $password,
    'test_mode' => getenv('VAKIF_KATILIM_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
];
$paymentUrl = getenv('VAKIF_KATILIM_PAYMENT_URL') ?: '';
$apiBaseUrl = getenv('VAKIF_KATILIM_API_BASE_URL') ?: '';
if ($paymentUrl !== '') {
    $config['payment_url'] = $paymentUrl;
}
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$client = PaymentClient::vakifKatilim($config);

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId),
    currency: VakifKatilimCurrency::Try->value,
));
echo $threeD->html;

if ($_POST !== []) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $orderId,
        amount: $amount,
    ));
    echo ($verified->success ? 'authenticated' : 'failed') . PHP_EOL;

    if ($verified->success && $verified->mpiTransactionId !== null) {
        $paidThreeD = $client->pay(new PaymentRequest(
            amount: $amount,
            order: new Order($orderId),
            mpiTransactionId: $verified->mpiTransactionId,
        ));
        echo $paidThreeD->status->value . PHP_EOL;
    }
}

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: VakifKatilimCurrency::Try->value,
));
// Dövizli POS: currency: VakifKatilimCurrency::Usd->value  → FECCurrencyCode 0840
// RUB: currency: VakifKatilimCurrency::Rub->value  → FECCurrencyCode 0810
echo $form->html;

$payload = $_POST !== [] ? $_POST : $_GET;
$paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
    payload: $payload,
    orderId: $orderId,
    amount: $amount,
));
echo $paid->status->value . PHP_EOL;

$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
echo ($query->status ?? '') . PHP_EOL;

$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
echo ($detail->status ?? '') . PHP_EOL;

// $range = $client->query(new QueryRequest(
//     startDate: '2020-12-01',
//     endDate: '2020-12-25',
//     amount: $amount,
//     authCode: '831168',
//     orderId: $orderId,
// ));

if (!$query->success) {
    return;
}

$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: $orderId,
));
echo $cancel->status->value . PHP_EOL;

// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10046'),
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: 'SIP-10046',
//     amount: $amount,
// ));
// Kısmi kapama: amount yetkili tutardan küçükse PreAuthorizationPartialClose gider.
// $partialCapture = $client->capture(new CaptureRequest(
//     referenceTransactionId: 'SIP-10046',
//     amount: 5000,
// ));
// Ön provizyon iptali / iadesi: sorgu authorized ise PreAuthorizationReversal / PreAuthorizationDrawBack gider.
// $preAuthCancel = $client->cancel(new CancelRequest(referenceTransactionId: 'SIP-10046'));
// $preAuthRefund = $client->refund(new RefundRequest(referenceTransactionId: 'SIP-10046', orderId: 'SIP-10046'));
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $orderId,
//     amount: 5000,
//     orderId: $orderId,
// ));

// Non3D satış allow_non_secure ister. Mail order açık kart mail_order ister. İkisi birden açıksa mail order seçilir. Sigorta mail order maskeli kart ve identity_tax_number ister.
// $nonSecure = PaymentClient::vakifKatilim($config + ['allow_non_secure' => true]);
// $paidNonSecure = $nonSecure->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10049'),
// ));
// $mailOrder = PaymentClient::vakifKatilim($config + ['mail_order' => true]);
// $paidMailOrder = $mailOrder->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10050'),
// ));
// $insurance = PaymentClient::vakifKatilim($config + ['identity_tax_number' => '10070186788']);
// $paidInsurance = $insurance->pay(new PaymentRequest(
//     amount: $amount,
//     card: new Card('123456*7890', '06', '2025', null, 'Test User'),
//     order: new Order('SIP-10051'),
// ));
// Fatura: payment_type 2; iptalde PaymentType 3 gider.
// $invoice = PaymentClient::vakifKatilim($config + ['payment_type' => '2']);

// Satış: kart varsa pay() 3D Model HTML döner; kart yoksa ortak ödeme formunu raw içinde döner. Ayrı bir sipariş no kullanın.
// $pending = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
// ));
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $orderId,
//     orderId: $orderId,
// ));

// Kart saklama: CardSave CardGuid döner; satış panCode ile MailOrderSale olur.
// $token = $client->tokenize(new TokenizeRequest(
//     customerNumber: '200',
//     card: $card,
// ));
// $cards = $client->listCards(new ListCardsRequest('200'));
// $tokenSale = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10048'),
//     panCode: $token->panCode,
//     customerNumber: '200',
// ));
// $deleted = $client->deleteCard(new DeleteCardRequest('200', $token->panCode ?? ''));
