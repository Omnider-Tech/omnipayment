<?php

declare(strict_types=1);

/**
 * Vakıfbank PayFlex kullanım örnekleri.
 *
 *   composer install
 *   cp .env.example .env
 *   php example/vakifbank_payflex.php
 *
 * Canlı istek yalnızca kimlik bilgileri ve VAKIFBANK_RUN_EXAMPLES=1 varken gider.
 * Yorum satırlarındaki çıktılar örnek response DTO değerleridir.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use OmniPayment\Gateways\PayFlex\PayFlexCurrency;
use OmniPayment\Models\AgricultureInstallment;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\AgricultureCardRequest;
use OmniPayment\Models\Request\AgricultureFlexRefundRequest;
use OmniPayment\Models\Request\AgricultureFlexSaleRequest;
use OmniPayment\Models\Request\AgricultureSaleRequest;
use OmniPayment\Models\Request\CampaignQueryRequest;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CardVerificationRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PointQueryRequest;
use OmniPayment\Models\Request\PointSaleRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;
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

$merchantId = getenv('VAKIFBANK_MERCHANT_ID') ?: '';
$password = getenv('VAKIFBANK_PASSWORD') ?: '';
$terminalNo = getenv('VAKIFBANK_TERMINAL_NO') ?: '';
$runLive = getenv('VAKIFBANK_RUN_EXAMPLES') === '1'
    && $merchantId !== ''
    && $password !== ''
    && $terminalNo !== '';

$card = new Card('5521010140829928', '12', '2029', '000', 'Test User');
$successUrl = getenv('VAKIFBANK_SUCCESS_URL') ?: 'https://merchant.example/ok';
$failureUrl = getenv('VAKIFBANK_FAILURE_URL') ?: 'https://merchant.example/fail';

if (!$runLive) {
    echo "Örnekler example/vakifbank_payflex.php içindedir. Canlı istek için kimlik bilgileri ve VAKIFBANK_RUN_EXAMPLES=1 gerekir.\n";
    return;
}

$client = PaymentClient::vakifbank([
    'merchant_id' => $merchantId,
    'password' => $password,
    'terminal_no' => $terminalNo,
    'test_mode' => getenv('VAKIFBANK_TEST_MODE') !== 'false',
]);

$nonSecure = PaymentClient::vakifbank([
    'merchant_id' => $merchantId,
    'password' => $password,
    'terminal_no' => $terminalNo,
    'test_mode' => getenv('VAKIFBANK_TEST_MODE') !== 'false',
    'allow_non_secure' => true,
]);

// ---------------------------------------------------------------------------
// 3D Secure: enrollment → ACS formu → callback doğrulama → Sale
// ---------------------------------------------------------------------------
$form = $client->createThreeDForm(new ThreeDFormRequest(
    amount: 1050,
    card: $card,
    successUrl: $successUrl,
    failureUrl: $failureUrl,
    order: new Order('order-1001'),
    clientIp: '1.1.1.1',
    currency: PayFlexCurrency::Try->value,
));
// Recurring 3D: isRecurring: true, recurringFrequency: 1, recurringFrequencyType: 'Month',
// recurringEndDate: '20271231', recurringInstallmentCount: 12, recurringTriggerDate: '20270125'
// Dövizli POS: currency: PayFlexCurrency::Usd->value  → Currency 840
// ThreeDFormResponse örneği:
// enrolled: true
// status: Y
// acsUrl: https://acs.example/start
// paReq: pareq-token
// md: md-token
// verifyEnrollmentRequestId: enroll-1
// html: <form method="post" action="https://acs.example/start">...</form>
echo $form->html;

if ($_POST !== []) {
    $verified = $client->verify(new VerifyRequest(
        payload: $_POST,
        verifyEnrollmentRequestId: $form->verifyEnrollmentRequestId,
        amount: 1050,
        currency: PayFlexCurrency::Try->value,
    ));
    // VerifyResponse örneği:
    // success: true
    // status: Y
    // mdStatus: 1
    // eci: 05
    // cavv: cavv-token
    // mpiTransactionId: enroll-1
    // amount: 1050
    // currency: TRY
    // installment: 1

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
    // PaymentResponse örneği:
    // success: true
    // status: paid
    // transactionId: tx-3d-1
    // orderId: order-1001
    // authCode: 11234
    // rrn: 201101240006
    // resultCode: 0000
    // resultDetail: İŞLEM BAŞARILI
    // installment: 1
    echo $payment->transactionId . PHP_EOL;
}

// ---------------------------------------------------------------------------
// Non-secure Sale — varsayılan kapalı; allow_non_secure ve banka yetkisi gerekir
// ---------------------------------------------------------------------------
$sale = $nonSecure->pay(new PaymentRequest(
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    order: new Order('order-1001'),
    clientIp: '1.1.1.1',
));
// PaymentResponse örneği:
// success: true
// status: paid
// transactionId: tx-sale-1
// resultCode: 0000
echo $sale->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Eşit taksit — NumberOfInstallments >= 2; peşin işlemde alan gönderilmez
// ---------------------------------------------------------------------------
$installmentSale = $nonSecure->pay(new PaymentRequest(
    amount: 1050,
    card: $card,
    clientIp: '1.1.1.1',
    installment: 3,
));
// PaymentResponse örneği:
// success: true
// installment: 3
// resultCode: 0000
echo $installmentSale->installment . PHP_EOL;

// ---------------------------------------------------------------------------
// Ön provizyon + kapama
// ---------------------------------------------------------------------------
$auth = $nonSecure->preAuth(new PreAuthRequest(
    amount: 1050,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    clientIp: '1.1.1.1',
));
// PreAuthResponse örneği:
// success: true
// status: authorized
// transactionId: tx-auth-1
// resultCode: 0000

$capture = $client->capture(new CaptureRequest(
    referenceTransactionId: $auth->transactionId ?? '',
    amount: 1050,
    clientIp: '1.1.1.1',
));
// CaptureResponse örneği:
// success: true
// status: captured
// transactionId: tx-capture-1
// resultCode: 0000
echo $capture->transactionId . PHP_EOL;

// ---------------------------------------------------------------------------
// İptal, iade, kısmi iade
// ---------------------------------------------------------------------------
$cancel = $client->cancel(new CancelRequest(
    referenceTransactionId: 'tx-sale-1',
    clientIp: '1.1.1.1',
));
// CancelResponse örneği:
// success: true
// status: cancelled
// transactionId: tx-cancel-1
// resultCode: 0000

$refund = $client->refund(new RefundRequest(
    referenceTransactionId: 'tx-sale-1',
    amount: 1050,
    clientIp: '1.1.1.1',
));
// RefundResponse örneği:
// success: true
// status: refunded
// transactionId: tx-refund-1
// resultCode: 0000

$partial = $client->partialRefund(new PartialRefundRequest(
    referenceTransactionId: 'tx-sale-1',
    amount: 250,
    clientIp: '1.1.1.1',
));
// PartialRefundResponse örneği:
// success: true
// status: refunded
// transactionId: tx-partial-1
// resultCode: 0000
echo $cancel->status->value . ' ' . $refund->status->value . ' ' . $partial->status->value . PHP_EOL;

// ---------------------------------------------------------------------------
// Search — timeout sonrası işlem akıbeti
// ---------------------------------------------------------------------------
$query = $client->query(new QueryRequest(transactionId: 'tx-sale-1'));
// QueryResponse örneği:
// success: true
// resultCode: 0000
// transactions: [
//   [TransactionId: tx-sale-1, ResultCode: 0000, CurrencyAmount: 10.50]
// ]
echo count($query->transactions) . PHP_EOL;

// ---------------------------------------------------------------------------
// Reversal — finansal sonuç belirsizse Search sonrası teknik iptal
// ---------------------------------------------------------------------------
$reversal = $client->reversal(new ReversalRequest(
    referenceTransactionId: 'tx-sale-1',
    clientIp: '1.1.1.1',
));
// ReversalResponse örneği:
// success: true
// status: reversed
// transactionId: tx-reversal-1
// resultCode: 0000
echo $reversal->transactionId . PHP_EOL;

// ---------------------------------------------------------------------------
// Vade farklı taksit
// ---------------------------------------------------------------------------
$quote = $client->queryInstallments(new InstallmentQueryRequest(
    amount: 1000,
    card: $card,
    installment: 5,
    clientIp: '1.1.1.1',
));
// InstallmentQueryResponse örneği:
// success: true
// installment: 5
// amount: 1000
// vftAmount: 1036
// currency: TRY
// resultCode: 0000

$vft = $nonSecure->vftPay(new PaymentRequest(
    amount: 1000,
    card: $card,
    clientIp: '1.1.1.1',
    installment: 5,
));
// PaymentResponse örneği:
// success: true
// installment: 5
// vftAmount: 1036
// resultCode: 0000
echo ($quote->vftAmount ?? 0) . ' ' . ($vft->vftAmount ?? 0) . PHP_EOL;

// ---------------------------------------------------------------------------
// Kart saklama, listeleme, PanCode satış, silme
// ---------------------------------------------------------------------------
$customer = $client->createCustomer(new CreateCustomerRequest(
    customerNumber: '1001',
    name: 'Test User',
    email: 'user@example.com',
));
// CustomerResponse örneği:
// success: true
// customerNumber: 1001
// alreadyExists: false
// resultCode: 0000

$token = $client->tokenize(new TokenizeRequest(
    '1001',
    new Card('5521010140829928', '12', '2029', holderName: 'Test User'),
));
// TokenizeResponse örneği:
// success: true
// customerNumber: 1001
// panCode: 112314AASDFSAASDASDFA234
// resultCode: 0000

$cards = $client->listCards(new ListCardsRequest('1001'));
// ListCardsResponse örneği:
// success: true
// customerNumber: 1001
// pageIndex: 1
// pageSize: 50
// cards: [
//   StoredCard {
//     customerNumber: 1001
//     panCode: 112314AASDFSAASDASDFA234
//     panMasked: 552101******9928
//     expireDate: 202912
//     cardHolderName: Test User
//     isActive: true
//   }
// ]
// PAN / CVV cevapta yer almaz.

$tokenSale = $client->pay(new PaymentRequest(
    amount: 1050,
    clientIp: '1.1.1.1',
    panCode: $token->panCode,
    customerNumber: '1001',
));
// PaymentResponse örneği:
// success: true
// status: paid
// transactionId: tx-token-1
// resultCode: 0000

$updatedCustomer = $client->updateCustomer(new CreateCustomerRequest(
    customerNumber: '1001',
    name: 'Test User Updated',
    email: 'user@example.com',
));
// CustomerResponse örneği:
// success: true
// customerNumber: 1001
// alreadyExists: false
// resultCode: 0000

$updatedCard = $client->updateCard(new UpdateCardRequest(
    '1001',
    $token->panCode ?? '',
    new Card('5521010140829928', '11', '2030', holderName: 'Test User'),
));
// TokenizeResponse örneği:
// success: true
// customerNumber: 1001
// panCode: 112314AASDFSAASDASDFA234
// resultCode: 0000

$deleted = $client->deleteCard(new DeleteCardRequest('1001', $token->panCode ?? ''));
// DeleteCardResponse örneği:
// success: true
// customerNumber: 1001
// panCode: 112314AASDFSAASDASDFA234
// resultCode: 0000
echo $customer->customerNumber . ' ' . $updatedCustomer->resultCode . ' ' . $updatedCard->resultCode . ' ' . count($cards->cards) . ' ' . $tokenSale->resultCode . ' ' . $deleted->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Puan
// ---------------------------------------------------------------------------
$points = $client->queryPoints(new PointQueryRequest($card, '1.1.1.1'));
// PointQueryResponse örneği:
// success: true
// totalPoint: 11926
// transactionId: tx-point-search-1
// resultCode: 0000

$pointSale = $nonSecure->payWithPoints(new PointSaleRequest(1007, $card, '1.1.1.1'));
// PaymentResponse örneği:
// success: true
// status: paid
// transactionId: tx-point-sale-1
// resultCode: 0000
echo $points->totalPoint . ' ' . $pointSale->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Tarım kart
// ---------------------------------------------------------------------------
$tkSale = $nonSecure->agricultureSale(new AgricultureSaleRequest(
    amount: 160000,
    card: $card,
    maturityPeriod: 4,
    frequency: 1,
    clientIp: '1.1.1.1',
));
// PaymentResponse örneği:
// success: true
// transactionId: tx-tk-sale-1
// resultCode: 0000

$tkFlex = $nonSecure->agricultureFlexSale(new AgricultureFlexSaleRequest(
    amount: 9050,
    card: $card,
    installments: [
        new AgricultureInstallment('20200201', 8000),
        new AgricultureInstallment('20200528', 1050),
    ],
    clientIp: '1.1.1.1',
));
// PaymentResponse örneği:
// success: true
// transactionId: tx-tk-flex-1
// installment: 2
// resultCode: 0000

$limits = $client->agricultureLimit(new AgricultureCardRequest($card, '1.1.1.1'));
// AgricultureLimitResponse örneği:
// success: true
// limits: [
//   [type: Genel Ana Bayi, limit: 3000000],
//   [type: Ozel Panko Birlik, limit: 10000]
// ]

$plans = $client->agriculturePlan(new AgricultureCardRequest($card, '1.1.1.1'));
// AgriculturePlanResponse örneği:
// success: true
// plans: [
//   [maturityPeriod: 8, frequency: 1],
//   [maturityPeriod: 3, frequency: 3]
// ]

$tkRefund = $client->agricultureFlexRefund(new AgricultureFlexRefundRequest(
    referenceTransactionId: $tkFlex->transactionId ?? '',
    amount: 4162,
    installments: [
        new AgricultureInstallment('20170417', 1700),
        new AgricultureInstallment('20170430', 350),
        new AgricultureInstallment('20170609', 2112),
    ],
    clientIp: '1.1.1.1',
));
// RefundResponse örneği:
// success: true
// status: refunded
// resultCode: 0000
echo $tkSale->resultCode . ' ' . count($limits->limits) . ' ' . count($plans->plans) . ' ' . $tkRefund->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Recurring
// ---------------------------------------------------------------------------
$recurring = $nonSecure->createRecurring(new RecurringRequest(
    amount: 2000,
    card: $card,
    frequencyType: 'Month',
    frequency: 1,
    installmentCount: 12,
    triggerDate: '20270125',
    clientIp: '1.1.1.1',
    order: new Order('instruction-1001'),
));
// PaymentResponse örneği:
// success: true
// transactionId: tx-recurring-1
// orderId: instruction-1001
// resultCode: 0000

$recurringQuery = $client->queryRecurring(new RecurringQueryRequest('instruction-1001'));
// RecurringQueryResponse örneği:
// success: true
// batchOrderId: instruction-1001
// totalAmount: 2000
// items: [
//   [Date: 20270125, Amount: 1.67, BatchTransactionSumStatus: Pending]
// ]

$recurringUpdate = $client->updateRecurring(new RecurringUpdateRequest(
    batchOrderId: 'instruction-1001',
    status: 'Pending',
    newProcessTime: '2027-02-25',
));
// RecurringUpdateResponse örneği:
// success: true
// batchOrderId: instruction-1001
// resultCode: 0000
echo $recurring->orderId . ' ' . $recurringQuery->batchOrderId . ' ' . $recurringUpdate->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Mutabakat
// ---------------------------------------------------------------------------
$settlement = $client->settlement(new SettlementRequest('2026-12-01', '2026-12-25'));
// SettlementResponse örneği:
// success: true
// totalCount: 50
// totals: [
//   SettlementTotal { type: Sale, count: 12, amount: 123200, currency: TRY }
// ]

$detail = $client->settlementDetail(new SettlementDetailRequest('2026-12-01', '2026-12-25'));
// SettlementDetailResponse örneği:
// success: true
// pageIndex: 1
// pageSize: 50
// totalItemCount: 2
// transactions: [ [TransactionId: tx-sale-1, CurrencyAmount: 10.50] ]

$openBatch = $client->openBatch();
// OpenBatchResponse örneği:
// success: true
// terminalId: VP000579
// batchNo: 28
// totalCount: 3
echo $settlement->totalCount . ' ' . $detail->totalItemCount . ' ' . $openBatch->totalCount . PHP_EOL;

// ---------------------------------------------------------------------------
// Alt bayi — ayrı metot yok; config ile açılır
// type 1: ana bayi, type 2: alt bayi (sub_merchant_id zorunlu)
// ---------------------------------------------------------------------------
$subMerchant = PaymentClient::vakifbank([
    'merchant_id' => $merchantId,
    'password' => $password,
    'terminal_no' => $terminalNo,
    'test_mode' => getenv('VAKIFBANK_TEST_MODE') !== 'false',
    'merchant_type' => 2,
    'sub_merchant_id' => getenv('VAKIFBANK_SUB_MERCHANT_ID') ?: '',
]);
$subSale = $subMerchant->pay(new PaymentRequest(
    amount: 1050,
    card: $card,
    clientIp: '1.1.1.1',
    eci: '05',
    cavv: 'cavv-token',
    mpiTransactionId: 'enroll-1',
));
// PaymentResponse örneği:
// success: true
// transactionId: tx-sub-1
// resultCode: 0000
// İstek XML'ine MerchantType=2 ve HostSubMerchantId eklenir.
echo $subSale->resultCode . PHP_EOL;

// ---------------------------------------------------------------------------
// Surcharge — Sale + SurchargeAmount (SDK minor unit, bankaya noktasız kuruş)
// ---------------------------------------------------------------------------
$surcharge = $nonSecure->pay(new PaymentRequest(
    amount: 199,
    currency: PayFlexCurrency::Try->value,
    card: $card,
    order: new Order('surcharge-1001'),
    clientIp: '1.1.1.1',
    surchargeAmount: 124,
));
// PaymentResponse örneği:
// success: true
// status: paid
// transactionId: tx-surcharge-1
// surchargeAmount: 124
// resultCode: 0000
echo ($surcharge->surchargeAmount ?? 0) . PHP_EOL;

// ---------------------------------------------------------------------------
// Kampanya sorgu
// ---------------------------------------------------------------------------
$campaigns = $client->queryCampaigns(new CampaignQueryRequest());
// CampaignQueryResponse örneği:
// success: true
// hostResponseCode: 000
// hostResponseMessage: Query successful
// campaigns: [
//   Campaign { description: ARTI 2 TAKSİT VE 3 AY ERTELEME }
// ]
echo count($campaigns->campaigns) . PHP_EOL;

// ---------------------------------------------------------------------------
// Kart aktiflik — CardTest; banka 1.01 TL alır ve otomatik iptal eder
// ---------------------------------------------------------------------------
$cardTest = $client->verifyCard(new CardVerificationRequest($card, '1.1.1.1'));
// CardVerificationResponse örneği:
// success: true
// transactionId: tx-cardtest-1
// amount: 101
// currency: TRY
// resultCode: 0000
// PAN / CVV cevapta yer almaz.
echo $cardTest->resultCode . PHP_EOL;

// Half secure kapalıdır. Status=A veya ECI 01/06/07 ile verify/pay reddedilir.
