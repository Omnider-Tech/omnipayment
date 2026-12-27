<?php

declare(strict_types=1);

/**
 * iyzico kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/iyzico.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve IYZICO_RUN_EXAMPLES=1 varken gider.
 * Desteklenmeyen metotlar (updateCard, verifyCard, queryPoints, payWithPoints, tarım, kampanya) bu dosyada yoktur.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\Iyzico\IyzicoCurrency;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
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

$apiKey = getenv('IYZICO_API_KEY') ?: '';
$secretKey = getenv('IYZICO_SECRET_KEY') ?: '';
$runLive = getenv('IYZICO_RUN_EXAMPLES') === '1'
    && $apiKey !== ''
    && $secretKey !== '';

$successUrl = getenv('IYZICO_SUCCESS_URL') ?: 'https://merchant.example/ok';
$errorUrl = getenv('IYZICO_ERROR_URL') ?: 'https://merchant.example/fail';
$orderId = 'SIP-10045';
$amount = 14990;
$card = new Card('5528790000000008', '12', '2030', '123', 'John Doe');

if (!$runLive) {
    echo "Örnekler example/iyzico.php içindedir. Canlı istek için kimlik bilgileri ve IYZICO_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$config = [
    'api_key' => $apiKey,
    'secret_key' => $secretKey,
    'test_mode' => getenv('IYZICO_TEST_MODE') !== 'false',
    'success_url' => $successUrl,
    'error_url' => $errorUrl,
    'buyer' => [
        'id' => 'BY789',
        'name' => 'John',
        'surname' => 'Doe',
        'identityNumber' => '74300864791',
        'email' => 'buyer@example.com',
        'gsmNumber' => '+905350000000',
        'registrationAddress' => 'Istanbul',
        'city' => 'Istanbul',
        'country' => 'Turkey',
    ],
];

$apiBaseUrl = getenv('IYZICO_API_BASE_URL') ?: '';
if ($apiBaseUrl !== '') {
    $config['api_base_url'] = $apiBaseUrl;
}

$payPosSecret = getenv('IYZICO_PAYPOS_SECRET_KEY') ?: '';
if ($payPosSecret !== '') {
    $config['paypos_secret_key'] = $payPosSecret;
}

$client = PaymentClient::iyzico($config);

// Servis sağlık kontrolü
echo json_encode($client->healthCheck(), JSON_UNESCAPED_UNICODE) . PHP_EOL;

// BIN sorgulama
echo json_encode($client->queryBin('55287900'), JSON_UNESCAPED_UNICODE) . PHP_EOL;

// Taksit sorgulama
$installments = $client->queryInstallments(new InstallmentQueryRequest(
    amount: $amount,
    card: $card,
    installment: 3,
    order: new Order($orderId),
));
echo ($installments->vftAmount ?? 0) . PHP_EOL;

// Ortak ödeme formu (Checkout Form). Kart iyzico sayfasında alınır.
$form = $client->createPaymentForm(new PaymentFormRequest(
    amount: $amount,
    order: new Order($orderId),
    successUrl: $successUrl,
    errorUrl: $errorUrl,
    currency: IyzicoCurrency::Try->value,
));
// currency verilmezse TRY gider. USD, EUR, GBP, CHF, NOK, RUB seçilebilir.
// currency: IyzicoCurrency::Usd->value
echo $form->html;

if ($_GET !== [] || $_POST !== []) {
    $payload = $_POST !== [] ? $_POST : $_GET;
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: $payload,
        orderId: $orderId,
        amount: $amount,
    ));
    echo $paid->status->value . PHP_EOL;
} else {
    $paid = $client->verifyPaymentForm(new PaymentFormVerifyRequest(
        payload: [],
        orderId: $orderId,
        amount: $amount,
    ));
    echo $paid->status->value . PHP_EOL;
}

// İşlem sorgulama
$query = $client->query(new QueryRequest(
    orderId: $orderId,
    amount: $amount,
));
echo ($query->status ?? '') . PHP_EOL;

// Detaylı işlem sorgulama
$detail = $client->queryDetailed(new QueryDetailedRequest($orderId));
echo ($detail->status ?? '') . PHP_EOL;

if (!$query->success) {
    return;
}

$paymentId = (string) ($query->transactions[0]['transactionid'] ?? $orderId);

// İptal
$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: $paymentId,
));
echo $cancel->status->value . PHP_EOL;

// ---------------------------------------------------------------------------
// Aşağıdaki çağrılar ayrı siparişlerde denenir. Aynı order.id tekrar kullanılmaz.
// ---------------------------------------------------------------------------

// Satış: kart yoksa Checkout Form, kart varsa Non3D (allow_non_secure gerekir)
// $sale = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10046'),
// ));
// $nonSecure = PaymentClient::iyzico($config + ['allow_non_secure' => true]);
// $cardSale = $nonSecure->pay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10047'),
// ));
// $tokenSale = $nonSecure->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10048'),
//     panCode: 'card-token-1',
//     customerNumber: 'card-user-1',
// ));

// 3D Secure formu, dönüş doğrulama, tahsilatı tamamlama
// $threeD = $client->createThreeDForm(new ThreeDFormRequest(
//     amount: $amount,
//     card: $card,
//     successUrl: $successUrl,
//     failureUrl: $errorUrl,
//     order: new Order('SIP-10049'),
// ));
// echo $threeD->html;
// $verified = $client->verify(new VerifyRequest(
//     payload: $_POST,
//     verifyEnrollmentRequestId: 'SIP-10049',
//     amount: $amount,
// ));
// $paid3d = $client->pay(new PaymentRequest(
//     amount: $amount,
//     order: new Order('SIP-10049'),
//     mpiTransactionId: $verified->mpiTransactionId,
// ));

// 3D ön provizyon formu
// $threeDPreAuth = $client->createThreeDPreAuthForm(new ThreeDFormRequest(
//     amount: $amount,
//     card: $card,
//     successUrl: $successUrl,
//     failureUrl: $errorUrl,
//     order: new Order('SIP-10050'),
// ));

// Ön provizyon ve kapama
// $preAuth = $client->preAuth(new PreAuthRequest(
//     amount: $amount,
//     order: new Order('SIP-10051'),
// ));
// $capture = $client->capture(new CaptureRequest(
//     referenceTransactionId: '24478123',
//     amount: $amount,
// ));

// Kısmi iade, tam iade, kalem iadesi
// $partial = $client->partialRefund(new PartialRefundRequest(
//     referenceTransactionId: $paymentId,
//     amount: 5000,
//     orderId: $orderId,
// ));
// $refund = $client->refund(new RefundRequest(
//     referenceTransactionId: $paymentId,
//     orderId: $orderId,
// ));
// $itemRefund = $client->refund(new RefundRequest(
//     referenceTransactionId: $paymentId,
//     amount: 1000,
//     transactionId: '26509581',
// ));

// Vade farklı taksitli satış
// $vft = $client->vftPay(new PaymentRequest(
//     amount: $amount,
//     card: $card,
//     order: new Order('SIP-10052'),
//     installment: 3,
// ));

// Pay with iyzico formu
// $pwi = $client->createPayWithIyzicoForm(new PaymentFormRequest(
//     amount: $amount,
//     order: new Order('SIP-10053'),
//     successUrl: $successUrl,
//     errorUrl: $errorUrl,
// ));

// BKM initialize / retrieve
// $bkm = $client->initializeBkm(new PaymentFormRequest(
//     amount: $amount,
//     order: new Order('SIP-10055'),
//     successUrl: $successUrl,
//     errorUrl: $errorUrl,
// ));
// $bkmResult = $client->retrieveBkm((string) ($bkm['token'] ?? ''), 'SIP-10055');

// Müşteri oluşturma / güncelleme
// $customer = $client->createCustomer(new CreateCustomerRequest(
//     customerNumber: '11111111111',
//     name: 'John Doe',
//     email: 'buyer@example.com',
//     mobilePhone: '+905350000000',
//     address: 'Istanbul',
//     cityName: 'Istanbul',
// ));
// $updatedCustomer = $client->updateCustomer(new CreateCustomerRequest(
//     customerNumber: $customer->customerNumber,
//     name: 'John Doe',
//     email: 'buyer@example.com',
// ));

// Kart kaydetme, listeleme, silme
// $token = $client->tokenize(new TokenizeRequest(
//     customerNumber: '',
//     card: $card,
// ));
// $cards = $client->listCards(new ListCardsRequest($token->customerNumber));
// $deleted = $client->deleteCard(new DeleteCardRequest(
//     $token->customerNumber,
//     $token->panCode ?? '',
// ));

// Tekrarlayan ödeme / abonelik
// $recurring = $client->createRecurring(new RecurringRequest(
//     amount: $amount,
//     card: $card,
//     frequencyType: 'Month',
//     frequency: 1,
//     installmentCount: 12,
//     triggerDate: '20270125',
//     order: new Order('plan-ref-1'),
// ));
// $recurringQuery = $client->queryRecurring(new RecurringQueryRequest('sub-ref-1'));
// $recurringUpdate = $client->updateRecurring(new RecurringUpdateRequest(
//     batchOrderId: 'sub-ref-1',
//     status: 'cancel',
// ));
// $subscription = $client->subscriptionRequest('POST', '/v2/subscription/products?locale=tr', [
//     'name' => 'productName',
//     'description' => 'description',
// ]);

// Mutabakat ve raporlama
// $settlement = $client->settlement(new SettlementRequest('2026-12-01', '2026-12-25'));
// $settlementDetail = $client->settlementDetail(new SettlementDetailRequest('2026-12-25', '2026-12-25'));
// $openBatch = $client->openBatch(new OpenBatchRequest());
// $scroll = $client->reportingScroll('2026-12-25', 'SIP-10045');
// $transactions = $client->reportingTransactions('2026-12-25');
// $paymentReport = $client->reportingPayment($paymentId);
// $payout = $client->payoutCompleted('2026-12-25 16:52:39');
// $bounced = $client->bouncedPayments('2026-12-25 16:52:39');

// Pazaryeri
// $subMerchant = $client->createSubMerchant([
//     'name' => "John's market",
//     'email' => 'email@submerchantemail.com',
//     'gsmNumber' => '+905350000000',
//     'address' => 'Istanbul',
//     'iban' => 'TR180006200119000006672315',
//     'contactName' => 'John',
//     'contactSurname' => 'Doe',
//     'currency' => 'TRY',
//     'subMerchantExternalId' => 'external-1',
//     'identityNumber' => '1234567890',
//     'subMerchantType' => 'PERSONAL',
// ]);
// $updatedSubMerchant = $client->updateSubMerchant([
//     'subMerchantKey' => 'sub-merchant-key',
//     'iban' => 'TR180006200119000006672315',
// ]);
// $retrievedSubMerchant = $client->retrieveSubMerchant('external-1');
// $approved = $client->approveItem('26476059');
// $disapproved = $client->disapproveItem('26476059');
// $updatedItem = $client->updatePaymentItem([
//     'subMerchantKey' => 'sub-merchant-key',
//     'paymentTransactionId' => '26476059',
//     'subMerchantPrice' => 0.5,
// ]);

// iyzico Link
// $link = $client->createLink([
//     'name' => 'test',
//     'description' => 'description',
//     'price' => 80.0,
//     'currencyCode' => 'TRY',
//     'encodedImageFile' => 'abc',
//     'conversationId' => '123456',
// ]);
// $fastLink = $client->createFastLink([
//     'conversationId' => 'conversationID',
//     'description' => 'product-description',
//     'price' => 5.0,
//     'currencyCode' => 'TRY',
// ]);
// $updatedLink = $client->updateLink('LINK1', [
//     'name' => 'test',
//     'description' => 'description',
//     'price' => 80.0,
//     'currencyCode' => 'TRY',
// ]);
// $linkStatus = $client->updateLinkStatus('LINK1', 'ACTIVE');
// $links = $client->searchLinks(1, 10);
// $retrievedLink = $client->retrieveLink('LINK1');
// $deletedLink = $client->deleteLink('LINK1');

// Blacklist ve loyalty
// $client->addBlacklistedCard('card-user-1', 'card-token-1');
// $client->retrieveBlacklistedCard('5528790000000008');
// $client->removeBlacklistedCard('card-user-1', 'card-token-1');
// $loyalty = $client->inquireLoyalty($card, 'TRY');

// reversal() standart iyzico /payment/cancel kullanır. PayPos teknik iptali payPos() ile gider.
// PayPos / SoftPOS. get_auth_key ve logout paypos_secret_key ister.
// Satış, sorgulama ve teknik iptal Session-Key olarak session_key ister.
// $payPosAuth = $client->payPos('get_auth_key', [
//     'agent_id' => '1001',
//     'user_id' => 'osmano',
// ]);
// $payPosSale = $client->payPos('init_sale_transaction', [
//     'amount' => 1.0,
//     'reference_no' => 'SIP-10054',
//     'callback_url' => $successUrl,
//     'session_key' => 'PAYPOS_SESSION_KEY_PLACEHOLDER',
// ]);
// $payPosCheck = $client->payPos('check_transaction', [
//     'payment_session_id' => 'BD0CECBFBF99508C',
//     'session_key' => 'PAYPOS_SESSION_KEY_PLACEHOLDER',
// ]);
// $payPosReversal = $client->payPos('init_reversal_transaction', [
//     'xact_id' => 'xk_example',
//     'reference_no' => 'SIP-10054',
//     'callback_url' => $successUrl,
//     'session_key' => 'PAYPOS_SESSION_KEY_PLACEHOLDER',
// ]);
// $payPosLogout = $client->payPos('logout', [
//     'session_key' => 'PAYPOS_SESSION_KEY_PLACEHOLDER',
// ]);
// $webhook = $client->verifyWebhook($payload, [
//     'X-IYZ-SIGNATURE-V3' => $_SERVER['HTTP_X_IYZ_SIGNATURE_V3'] ?? '',
// ]);
