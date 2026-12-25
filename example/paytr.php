<?php

declare(strict_types=1);

/**
 * PayTR kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/paytr.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve PAYTR_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 *
 * Bildirim URL cevabı düz metin OK olmalıdır.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\PayTr\PayTrCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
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

$merchantId = getenv('PAYTR_MERCHANT_ID') ?: '';
$merchantKey = getenv('PAYTR_MERCHANT_KEY') ?: '';
$merchantSalt = getenv('PAYTR_MERCHANT_SALT') ?: '';
$runLive = getenv('PAYTR_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $merchantKey !== ''
    && $merchantSalt !== '';

$successUrl = getenv('PAYTR_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('PAYTR_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('4355084355084358', '12', '2030', '000', 'John Doe');
$utoken = getenv('PAYTR_UTOKEN') ?: '';
$ctoken = getenv('PAYTR_CTOKEN') ?: '';

if (!$runLive) {
    echo "Örnekler example/paytr.php içindedir. Canlı istek için kimlik bilgileri ve PAYTR_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::paytr([
    'merchant_id' => $merchantId,
    'merchant_key' => $merchantKey,
    'merchant_salt' => $merchantSalt,
    'test_mode' => getenv('PAYTR_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'email' => 'buyer@example.com',
    'api_base_url' => getenv('PAYTR_API_BASE_URL') ?: null,
]);

$formRequest = new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: PayTrCurrency::Try->value,
    customerEmail: 'buyer@example.com',
);

$form = $client->createPaymentForm($formRequest);
// PaymentFormResponse { action: https://www.paytr.com/odeme/guvenli/..., orderId: SIP-10045, amount: 14990 }

$eft = $client->createEftPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId . '-EFT'),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    customerEmail: 'buyer@example.com',
));
// PaymentFormResponse { action: https://www.paytr.com/odeme/api/... }

$threeD = $client->createThreeDForm(new ThreeDFormRequest(
    amount: $amount,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $errorUrl,
    order: new Order($orderId . '-3D'),
));
// ThreeDFormResponse { enrolled: true, acsUrl: https://www.paytr.com/odeme }

$bkm = $client->createBkmForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId . '-BKM'),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    customerEmail: 'buyer@example.com',
));
// ThreeDFormResponse { enrolled: true, fields.payment_type: bex }

$pending = $client->pay(new PaymentRequest(
    amount: $amount,
    order: new Order($orderId . '-PAY'),
    currency: PayTrCurrency::Try->value,
));
// PaymentResponse { success: true, status: pending, orderId: SIP-10045-PAY }

echo json_encode($client->queryBin('43550843'), JSON_UNESCAPED_UNICODE) . PHP_EOL;

$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 3,
    order: new Order($orderId),
));
echo ($installments->vftAmount ?? 0) . PHP_EOL;
echo json_encode($client->installmentRates($orderId), JSON_UNESCAPED_UNICODE) . PHP_EOL;

$link = $client->createLink([
    'name' => 'Ornek Urun Adi',
    'price' => $amount,
    'currency' => PayTrCurrency::Try->value,
    'max_installment' => '12',
    'link_type' => 'product',
    'min_count' => '1',
    'lang' => 'tr',
]);
// ['status' => 'success', 'id' => '...', 'link' => '...']
if (($link['id'] ?? '') !== '') {
    $client->sendLinkSms((string) $link['id'], '5555555555');
    $client->sendLinkEmail((string) $link['id'], 'buyer@example.com');
}
if (isset($_POST['callback_id'])) {
    $client->verifyLinkCallback(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
}

if (isset($_POST['hash'])) {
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
    echo $client->webhookAcknowledgement();
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
$history = $client->transactionHistory('2021-11-01 00:00:00', '2021-11-03 00:00:00');
$refund = $client->refund(new RefundRequest(referenceTransactionId: $orderId, amount: $amount, orderId: $orderId));
$partial = $client->partialRefund(new PartialRefundRequest(referenceTransactionId: $orderId, amount: 1000, orderId: $orderId));
$transfer = $client->platformTransfer([
    'merchant_oid' => $orderId,
    'trans_id' => 'TRF-10045',
    'submerchant_amount' => 1000,
    'total_amount' => $amount,
    'transfer_name' => 'Ornek Transfer',
    'transfer_iban' => 'TR000000000000000000000000',
]);
$returned = $client->returnedTransfers('2021-11-01 00:00:00', '2021-11-03 00:00:00');
if (($transfer['trans_id'] ?? '') !== '') {
    $client->sendReturnedFromAccount((string) $transfer['trans_id'], [
        ['amount' => 1000, 'receiver' => 'Ornek Transfer', 'iban' => 'TR000000000000000000000000'],
    ]);
}
if (($link['id'] ?? '') !== '') {
    $client->deleteLink((string) $link['id']);
}

if ($utoken !== '') {
    $cards = $client->listCards(new ListCardsRequest($utoken));
    if ($ctoken !== '') {
        $stored = $client->createStoredCardThreeDForm(
            new PaymentFormRequest(
                amount: $amount,
                order: new Order($orderId . '-STORED'),
                successUrl: $successUrl,
                errorUrl: $errorUrl,
                customerEmail: 'buyer@example.com',
            ),
            $utoken,
            $ctoken,
            '000',
        );
        $deleted = $client->deleteCard(new DeleteCardRequest($utoken, $ctoken));
        echo $stored->verifyEnrollmentRequestId . PHP_EOL;
        echo ($deleted->success ? 'card-deleted' : 'card-delete-fail') . PHP_EOL;
    }
    echo count($cards->cards) . PHP_EOL;
}

echo $form->orderId . PHP_EOL;
echo $eft->orderId . PHP_EOL;
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;
echo $bkm->verifyEnrollmentRequestId . PHP_EOL;
echo $pending->status->value . PHP_EOL;
echo ($link['id'] ?? '') . PHP_EOL;
echo ($query->success ? 'query-ok' : 'query-fail') . PHP_EOL;
echo ($detail->status ?? '') . PHP_EOL;
echo (($history['status'] ?? '') === 'success' ? 'history-ok' : 'history-fail') . PHP_EOL;
echo ($refund->success ? 'refund-ok' : 'refund-fail') . PHP_EOL;
echo ($partial->success ? 'partial-ok' : 'partial-fail') . PHP_EOL;
echo (($transfer['status'] ?? '') === 'success' ? 'transfer-ok' : 'transfer-fail') . PHP_EOL;
echo (($returned['status'] ?? '') === 'success' ? 'returned-ok' : 'returned-fail') . PHP_EOL;
