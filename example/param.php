<?php

declare(strict_types=1);

/**
 * Param kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/param.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve PARAM_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Param\ParamCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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

$merchantId = getenv('PARAM_MERCHANT_ID') ?: '';
$username = getenv('PARAM_USERNAME') ?: '';
$password = getenv('PARAM_PASSWORD') ?: '';
$guid = getenv('PARAM_GUID') ?: '';
$runLive = getenv('PARAM_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $username !== ''
    && $password !== ''
    && $guid !== '';

$successUrl = getenv('PARAM_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('PARAM_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('4022774022774026', '12', '2030', '000', 'John Doe');

if (!$runLive) {
    echo "Örnekler example/param.php içindedir. Canlı istek için kimlik bilgileri ve PARAM_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::param([
    'merchant_id' => $merchantId,
    'username' => $username,
    'password' => $password,
    'guid' => $guid,
    'terminal_id' => getenv('PARAM_TERMINAL_ID') ?: $merchantId,
    'test_mode' => getenv('PARAM_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'api_base_url' => getenv('PARAM_API_BASE_URL') ?: null,
    'ks_url' => getenv('PARAM_KS_URL') ?: null,
    'talimat_url' => getenv('PARAM_TALIMAT_URL') ?: null,
    'gsm' => getenv('PARAM_GSM') ?: null,
    'sanalpos_id' => getenv('PARAM_SANALPOS_ID') ?: null,
    'merchant_uid' => getenv('PARAM_MERCHANT_UID') ?: null,
    'talimat_veri' => getenv('PARAM_TALIMAT_VERI') ?: null,
    'allow_non_secure' => getenv('PARAM_ALLOW_NON_SECURE') !== '0',
]);

$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: ParamCurrency::Try->value,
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

if (isset($_POST['mdStatus'])) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $orderId . '-3D',
        amount: $amount,
    ));
    if ($verified->success) {
        $client->pay(new PaymentRequest(
            amount: $amount,
            order: new Order($orderId . '-3D'),
            mpiTransactionId: $verified->mpiTransactionId,
            cavv: $verified->cavv,
        ));
    }
}

if (isset($_POST['TURKPOS_RETVAL_Hash'])) {
    $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $_POST,
        orderId: $orderId,
        amount: $amount,
    ));
}

$query = $client->query(new QueryRequest(orderId: $orderId, amount: $amount));
$refund = $client->refund(new RefundRequest(referenceTransactionId: $orderId, amount: $amount, orderId: $orderId));
$partial = $client->partialRefund(new PartialRefundRequest(referenceTransactionId: $orderId, amount: 1000, orderId: $orderId));
$cancel = $client->cancel(new CancelRequest(referenceTransactionId: $orderId . '-CANCEL'));
$preAuth = $client->preAuth(new PreAuthRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-PRE'),
));
$capture = $client->capture(new CaptureRequest(referenceTransactionId: $orderId . '-PRE', amount: $amount));
$bin = $client->queryBin('402277');
$rates = $client->installmentRates();
$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 3,
));
$client->createCustomer(new CreateCustomerRequest(customerNumber: 'CUST-1', name: 'John Doe'));
$client->updateCustomer(new CreateCustomerRequest(customerNumber: 'CUST-1', name: 'John Doe'));
$client->vftPay(new PaymentRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-VFT'),
    installment: 3,
));
$stored = $client->tokenize(new TokenizeRequest(customerNumber: 'CUST-1', card: $card));
$cards = $client->listCards(new ListCardsRequest(customerNumber: 'CUST-1'));
$history = $client->transactionHistory('12.12.2020 00:00:00', '12.12.2020 23:59:59');
$companyRates = $client->companyRates();
$updatedRates = $client->updateSpecialRates('1014', [
    'MO_1' => '100',
    'MO_2' => '100',
    'MO_12' => '-1',
]);
$legacy = $client->payLegacy(new PaymentRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-LEGACY'),
));
$posOdeme = $client->payPosOdeme(new PaymentRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-POS'),
));
$wns = $client->payWns(new PaymentRequest(
    amount: $amount,
    card: $card,
    order: new Order($orderId . '-WNS'),
));
$receiptQuery = $client->queryByReceipt('99', $orderId);
$receiptCancel = $client->cancelByReceipt('99');
$receiptRefund = $client->refundByReceipt('99', 1000);
$receiptMail = $client->sendReceipt('99', 'ops@example.com');
$ets = $client->etsKontrol('11111111111');
$shared = $client->createSharedPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId . '-ORTAK'),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
));
$sharedList = $client->sharedPaymentList('20.12.2020', '21.12.2020');
$hostReceipt = $client->sendHostReceipt('99', 'ops@example.com');
$merchantUid = getenv('PARAM_MERCHANT_UID') ?: '';
$talimatVeri = getenv('PARAM_TALIMAT_VERI') ?: '';
if ($merchantUid !== '') {
    $encrypted = $client->encryptInstructionCard($card->number, $merchantUid);
    echo ($encrypted['Result'] ?? '') . PHP_EOL;
}
if ($merchantUid !== '' && $talimatVeri !== '') {
    $talimat = ['Veri' => $talimatVeri, 'M_UID' => $merchantUid, 'T_ID' => '1000400', 'P' => '3'];
    $client->instructionPreview($talimat + ['KK_No' => $card->number, 'Tutar' => '11,51']);
    $client->instructionSave($talimat + ['KK_Sahibi' => 'John Doe', 'KK_No' => $card->number]);
    $client->instructionList($talimat);
    $client->instructionDetail($talimat);
    $client->instructionActivate($talimat);
    $client->instructionDeactivate($talimat);
}
if ($stored->panCode !== null) {
    $client->pay(new PaymentRequest(
        amount: $amount,
        order: new Order($orderId . '-KS'),
        panCode: $stored->panCode,
        customerNumber: 'CUST-1',
    ));
    $client->deleteCard(new DeleteCardRequest(customerNumber: 'CUST-1', panCode: $stored->panCode));
}

echo $form->orderId . PHP_EOL;
echo $threeD->verifyEnrollmentRequestId . PHP_EOL;
echo $pending->status->value . PHP_EOL;
echo ($query->success ? 'query-ok' : 'query-fail') . PHP_EOL;
echo ($refund->success ? 'refund-ok' : 'refund-fail') . PHP_EOL;
echo ($partial->success ? 'partial-ok' : 'partial-fail') . PHP_EOL;
echo ($cancel->success ? 'cancel-ok' : 'cancel-fail') . PHP_EOL;
echo ($preAuth->success ? 'preauth-ok' : 'preauth-fail') . PHP_EOL;
echo ($capture->success ? 'capture-ok' : 'capture-fail') . PHP_EOL;
echo (($bin['Sonuc'] ?? '') !== '' ? 'bin-ok' : 'bin-fail') . PHP_EOL;
echo (($rates['Sonuc'] ?? '') !== '' ? 'rates-ok' : 'rates-fail') . PHP_EOL;
echo ($installments->success ? 'installment-ok' : 'installment-fail') . PHP_EOL;
echo (count($cards->cards) >= 0 ? 'cards-ok' : 'cards-fail') . PHP_EOL;
echo (($history['Sonuc'] ?? '') !== '' ? 'history-ok' : 'history-fail') . PHP_EOL;
echo (($companyRates['Sonuc'] ?? '') !== '' ? 'company-rates-ok' : 'company-rates-fail') . PHP_EOL;
echo (($updatedRates['Sonuc'] ?? '') !== '' ? 'update-rates-ok' : 'update-rates-fail') . PHP_EOL;
echo ($legacy->success ? 'legacy-ok' : 'legacy-fail') . PHP_EOL;
echo ($posOdeme->success ? 'pos-ok' : 'pos-fail') . PHP_EOL;
echo ($wns->success ? 'wns-ok' : 'wns-fail') . PHP_EOL;
echo (($receiptQuery['Sonuc'] ?? '') !== '' ? 'receipt-query-ok' : 'receipt-query-fail') . PHP_EOL;
echo (($receiptCancel['Sonuc'] ?? '') !== '' ? 'receipt-cancel-ok' : 'receipt-cancel-fail') . PHP_EOL;
echo (($receiptRefund['Sonuc'] ?? '') !== '' ? 'receipt-refund-ok' : 'receipt-refund-fail') . PHP_EOL;
echo (($receiptMail['Sonuc'] ?? '') !== '' ? 'receipt-mail-ok' : 'receipt-mail-fail') . PHP_EOL;
echo (($ets['Sonuc'] ?? '') !== '' ? 'ets-ok' : 'ets-fail') . PHP_EOL;
echo $shared->orderId . PHP_EOL;
echo (($sharedList['Sonuc'] ?? '') !== '' ? 'shared-list-ok' : 'shared-list-fail') . PHP_EOL;
echo (($hostReceipt['Sonuc'] ?? '') !== '' ? 'host-receipt-ok' : 'host-receipt-fail') . PHP_EOL;
