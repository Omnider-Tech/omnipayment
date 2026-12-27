<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayTr;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPayTrServices;
use OmniPayment\Contracts\SupportsWebhookAcknowledgement;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayTr\Support\PayTrJson;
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
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Models\StoredCard;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\PayTrHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class PayTrGateway implements PaymentGatewayInterface, SupportsThreeD, SupportsPaymentForm, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsCardList, SupportsCardDeletion, SupportsInstallmentQuery, SupportsPayTrServices, SupportsWebhookAcknowledgement
{
    private HttpClient $http;

    private PayTrHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $merchantKey;

    private string $merchantSalt;

    private string $clientIp;

    private bool $testMode;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantId = $this->required('merchant_id', 'merchantId');
        $this->merchantKey = $this->required('merchant_key', 'merchantKey', 'secret_key');
        $this->merchantSalt = $this->required('merchant_salt', 'merchantSalt', 'password');
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $this->testMode = !empty($this->config['test_mode']);

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = $this->testMode ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new PayTrHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'paytr';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayTR pay().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('PayTR amount must be greater than 0.');
        }

        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $request->amount));
            if (!$query->success) {
                throw new PaymentException($query->resultDetail ?: 'PayTR payment was not confirmed.', $query->raw);
            }

            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Paid,
                transactionId: $query->transactions[0]['transactionid'] ?? $orderId,
                orderId: $orderId,
                authCode: PayTrJson::stringOrNull($query->raw['auth_code'] ?? null),
                rrn: null,
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: $query->raw,
                installment: max(1, $request->installment),
            );
        }

        if ($request->isTokenPayment()) {
            return $this->payStoredCard($request, $orderId);
        }

        if ($request->card !== null) {
            $this->assertNonSecure();

            return $this->nonSecure($request, $orderId);
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('PayTR pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
            customerEmail: $request->customer?->email,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'PayTR iFrame form is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->action,
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $form->orderId,
            ],
            installment: max(1, $request->installment),
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayTR payment form.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('PayTR amount must be greater than 0.');
        }

        $fields = $this->iframeFields(
            $orderId,
            $request->amount,
            $request->currency,
            $request->successUrl,
            $request->errorUrl,
            $request->clientIp ?? $this->clientIp,
            $request->customerEmail,
            $request->buyer,
            $request->billingAddress,
            $request->basketItems,
        );
        $raw = $this->requestToken($fields);
        $action = rtrim($this->endpoint('iframe'), '/') . '/' . $raw['token'];

        return new PaymentFormResponse(
            action: $action,
            html: $this->iframeHtml($action),
            fields: [],
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    public function createEftPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayTR EFT form.');
        }

        $email = $this->buyerValue($request->customerEmail, $request->buyer, 'email', 'email', 'customer@example.com');
        $clientIp = $request->clientIp ?? $this->clientIp;
        $paymentAmount = (string) $request->amount;
        $testMode = $this->testMode ? '1' : '0';
        $fields = [
            'merchant_id' => $this->merchantId,
            'user_ip' => $clientIp,
            'merchant_oid' => $orderId,
            'email' => $email,
            'payment_amount' => $paymentAmount,
            'payment_type' => 'eft',
            'paytr_token' => $this->hash->eftToken(
                $this->merchantId,
                $clientIp,
                $orderId,
                $email,
                $paymentAmount,
                'eft',
                $testMode,
                $this->merchantSalt,
                $this->merchantKey,
            ),
            'debug_on' => $this->testMode ? '1' : '0',
            'timeout_limit' => $this->timeoutLimit(),
            'test_mode' => $testMode,
        ];
        $userName = $this->buyerValue(null, $request->buyer, 'name', 'user_name', '');
        if ($userName !== '') {
            $fields['user_name'] = $userName;
        }
        $userPhone = $this->buyerValue(null, $request->buyer, 'gsm_number', 'user_phone', '');
        if ($userPhone !== '') {
            $fields['user_phone'] = $userPhone;
        }
        $bank = trim((string) ($this->config['eft_bank'] ?? ''));
        if ($bank !== '') {
            $fields['bank'] = $bank;
        }
        $tcNoLast5 = trim((string) ($this->config['tc_no_last5'] ?? ''));
        if ($tcNoLast5 !== '') {
            $fields['tc_no_last5'] = $tcNoLast5;
        }

        $raw = $this->requestToken($fields);
        $action = rtrim($this->endpoint('api'), '/') . '/odeme/api/' . $raw['token'];

        return new PaymentFormResponse(
            action: $action,
            html: $this->iframeHtml($action),
            fields: [],
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

            return $this->paymentFromQuery($query, $request->orderId);
        }

        $this->assertCallback($request->payload, $request->orderId);
        if (($request->payload['status'] ?? '') !== 'success') {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Failed,
                transactionId: PayTrJson::stringOrNull($request->payload['merchant_oid'] ?? null),
                orderId: $request->orderId,
                authCode: null,
                rrn: null,
                resultCode: PayTrJson::stringOrNull($request->payload['failed_reason_code'] ?? $request->payload['status'] ?? null),
                resultDetail: PayTrJson::stringOrNull($request->payload['failed_reason_msg'] ?? null),
                raw: $request->payload,
            );
        }

        $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

        return $this->paymentFromQuery($query, $request->orderId);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayTR 3D form.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('PayTR amount must be greater than 0.');
        }

        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->failureUrl, 'failureUrl');
        $fields = $this->directFields($request, $orderId, false);
        $html = $this->formBuilder->build($this->endpoint('direct'), $fields, 'PayTR');

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: $this->endpoint('direct'),
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $request->verifyEnrollmentRequestId ?: $orderId,
            html: $html,
            fields: $fields,
            raw: ['fields' => $fields],
        );
    }

    public function createStoredCardThreeDForm(
        PaymentFormRequest $request,
        string $utoken,
        string $ctoken,
        ?string $cvv = null,
        int $installment = 1,
    ): ThreeDFormResponse {
        $orderId = trim($request->order->id);
        if ($orderId === '' || trim($utoken) === '' || trim($ctoken) === '') {
            throw new PaymentException('PayTR stored card form requires order.id, utoken and ctoken.');
        }

        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->errorUrl, 'errorUrl');
        $fields = $this->directFields(
            new ThreeDFormRequest(
                amount: $request->amount,
                card: new Card('0000000000000000', '12', '2030', $cvv, 'Card Holder'),
                successUrl: $request->successUrl,
                failureUrl: $request->errorUrl,
                currency: $request->currency,
                order: new Order($orderId),
                installment: $installment,
                clientIp: $request->clientIp,
            ),
            $orderId,
            false,
            $utoken,
            $ctoken,
            true,
            $request->customerEmail,
            $request->basketItems,
        );
        $html = $this->formBuilder->build($this->endpoint('direct'), $fields, 'PayTR');

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: $this->endpoint('direct'),
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $orderId,
            html: $html,
            fields: $fields,
            raw: ['fields' => $fields],
        );
    }

    public function createBkmForm(PaymentFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayTR BKM Express form.');
        }

        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->errorUrl, 'errorUrl');
        PayTrJson::currency($request->currency);
        $email = $this->buyerValue($request->customerEmail, $request->buyer, 'email', 'email', 'customer@example.com');
        $amount = Currency::toDecimal($request->amount);
        $installment = PayTrJson::installment((int) ($this->config['installment'] ?? 1));
        $testMode = $this->testMode ? '1' : '0';
        $clientIp = $request->clientIp ?? $this->clientIp;
        $installmentOptions = trim((string) ($this->config['installment_options'] ?? ''));
        $fields = [
            'merchant_id' => $this->merchantId,
            'user_ip' => $clientIp,
            'merchant_oid' => $orderId,
            'email' => $email,
            'payment_type' => 'bex',
            'payment_amount' => $amount,
            'installment_count' => $installment,
            'test_mode' => $testMode,
            'merchant_ok_url' => $request->successUrl,
            'merchant_fail_url' => $request->errorUrl,
            'user_name' => $this->buyerValue(null, $request->buyer, 'name', 'user_name', 'Card Holder'),
            'user_address' => $this->buyerValue(null, $request->billingAddress, 'address', 'user_address', 'Address'),
            'user_phone' => $this->buyerValue(null, $request->buyer, 'gsm_number', 'user_phone', '5555555555'),
            'user_basket' => PayTrJson::directBasket($request->basketItems, $orderId, $request->amount),
            'debug_on' => $this->testMode ? '1' : '0',
            'client_lang' => $this->lang(),
            'timeout_limit' => $this->timeoutLimit(),
            'paytr_token' => $this->hash->bkmToken(
                $this->merchantId,
                $clientIp,
                $orderId,
                $email,
                $amount,
                'bex',
                $installment,
                $testMode,
                $installmentOptions,
                $this->merchantSalt,
                $this->merchantKey,
            ),
        ];
        if ($installmentOptions !== '') {
            $fields['installment_options'] = $installmentOptions;
        }
        $html = $this->formBuilder->build($this->endpoint('direct'), $fields, 'PayTR BKM Express');

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: $this->endpoint('direct'),
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $orderId,
            html: $html,
            fields: $fields,
            raw: ['fields' => $fields],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $orderId = trim($request->verifyEnrollmentRequestId);
        $this->assertCallback($request->payload, $orderId);
        $success = ($request->payload['status'] ?? '') === 'success';

        return new VerifyResponse(
            success: $success,
            status: $success ? 'authenticated' : 'failed',
            mdStatus: PayTrJson::stringOrNull($request->payload['status'] ?? null),
            eci: null,
            cavv: null,
            mpiTransactionId: $success ? $orderId : null,
            raw: $request->payload,
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $raw = $this->statusQuery($request);
        $orderId = trim((string) ($request->orderId ?? $request->transactionId));
        $success = ($raw['status'] ?? '') === 'success';
        $amount = PayTrJson::amountToMinor($raw['payment_amount'] ?? $raw['payment_total'] ?? null);
        if ($success && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('PayTR query amount does not match.', $raw);
        }

        return new QueryResponse(
            success: $success,
            resultCode: PayTrJson::stringOrNull($raw['status'] ?? $raw['err_no'] ?? null),
            resultDetail: PayTrJson::stringOrNull($raw['err_msg'] ?? $raw['status'] ?? null),
            transactions: $success ? [[
                'orderId' => $orderId,
                'transactionid' => $orderId,
                'amount' => $amount,
                'remainingAmount' => $amount,
                'authCode' => PayTrJson::stringOrNull($raw['auth_code'] ?? null),
                'maskedPan' => PayTrJson::stringOrNull($raw['masked_pan'] ?? null),
                'installment' => PayTrJson::stringOrNull($raw['taksit'] ?? null),
                'paymentType' => PayTrJson::stringOrNull($raw['odeme_tipi'] ?? null),
            ]] : [],
            raw: $raw,
            pending: false,
            status: $success ? 'paid' : 'failed',
        );
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $query = $this->query(new QueryRequest(orderId: $request->orderId));
        $amount = is_int($query->transactions[0]['amount'] ?? null) ? $query->transactions[0]['amount'] : PayTrJson::amountToMinor($query->raw['payment_amount'] ?? null);
        $refunds = [];
        $refundTotal = 0;
        $returns = $query->raw['returns'] ?? [];
        if (is_array($returns)) {
            foreach ($returns as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $refundAmount = PayTrJson::amountToMinor($item['return_amount'] ?? $item['amount'] ?? $item['payment_amount'] ?? null);
                $refundTotal += $refundAmount ?? 0;
                $refunds[] = [
                    'referenceNumber' => PayTrJson::stringOrNull($item['reference_no'] ?? $item['merchant_oid'] ?? $request->orderId),
                    'amount' => $refundAmount,
                    'transactionDate' => PayTrJson::stringOrNull($item['date_returned'] ?? $item['return_date'] ?? $item['date'] ?? null),
                ];
            }
        }
        $net = PayTrJson::amountToMinor($query->raw['net_tutar'] ?? null);

        return new QueryDetailedResponse(
            success: $query->success,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            orderId: $request->orderId,
            status: $query->status,
            transactionAmount: $amount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $net ?? ($amount !== null ? $amount - $refundTotal : null),
            refunds: $refunds,
            raw: $query->raw,
            pending: $query->pending,
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = trim((string) ($request->orderId ?: $request->referenceTransactionId));
        $amount = $request->amount;
        if ($amount === null) {
            $query = $this->query(new QueryRequest(orderId: $orderId));
            $amount = is_int($query->transactions[0]['amount'] ?? null) ? $query->transactions[0]['amount'] : null;
        }
        if ($amount === null || $amount <= 0) {
            throw new RefundException('PayTR refund amount must be greater than 0.');
        }

        return $this->refundAmount($orderId, $amount, RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = trim((string) ($request->orderId ?: $request->referenceTransactionId));
        if ($request->amount <= 0) {
            throw new RefundException('PayTR refund amount must be greater than 0.');
        }

        return $this->refundAmount($orderId, $request->amount, PartialRefundResponse::class);
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $utoken = trim($request->customerNumber);
        if ($utoken === '') {
            throw new PaymentException('PayTR utoken is required to list cards.');
        }

        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/capi/list', [
            'merchant_id' => $this->merchantId,
            'utoken' => $utoken,
            'paytr_token' => $this->hash->token($utoken, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') === 'error') {
            throw new PaymentException((string) ($raw['err_msg'] ?? 'PayTR card list failed.'), $raw);
        }

        $cards = [];
        foreach ($this->cardRows($raw) as $detail) {
            $month = PayTrJson::stringOrNull($detail['month'] ?? null);
            $year = PayTrJson::stringOrNull($detail['year'] ?? null);
            $cards[] = new StoredCard(
                customerNumber: $utoken,
                panCode: PayTrJson::stringOrNull($detail['ctoken'] ?? null),
                panMasked: PayTrJson::stringOrNull($detail['last_4'] ?? null) !== null
                    ? '************' . (string) $detail['last_4']
                    : null,
                expireDate: $month !== null && $year !== null ? $month . $year : null,
                cardHolderName: PayTrJson::stringOrNull($detail['c_name'] ?? null),
                isActive: true,
            );
        }

        return new ListCardsResponse(
            success: true,
            customerNumber: $utoken,
            cards: $cards,
            pageIndex: $request->pageIndex,
            pageSize: $request->pageSize,
            resultCode: 'success',
            resultDetail: 'success',
            raw: $raw,
        );
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $utoken = trim($request->customerNumber);
        $ctoken = trim($request->panCode);
        if ($utoken === '' || $ctoken === '') {
            throw new PaymentException('PayTR utoken and ctoken are required to delete a card.');
        }

        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/capi/delete', [
            'merchant_id' => $this->merchantId,
            'ctoken' => $ctoken,
            'utoken' => $utoken,
            'paytr_token' => $this->hash->token($ctoken . $utoken, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['err_msg'] ?? 'PayTR card delete failed.'), $raw);
        }

        return new DeleteCardResponse(
            success: true,
            customerNumber: $utoken,
            panCode: $ctoken,
            resultCode: PayTrJson::stringOrNull($raw['status']) ?? 'success',
            resultDetail: PayTrJson::stringOrNull($raw['err_msg'] ?? $raw['status']) ?? 'success',
            raw: $raw,
        );
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $bin = $this->binNumber($request->card);
        $binRaw = $this->queryBin($bin);
        $rates = $this->installmentRates($request->transactionId ?: $request->order?->id);
        $brand = strtolower((string) ($binRaw['brand'] ?? $this->config['card_type'] ?? ''));
        $vftAmount = $this->installmentTotal($request->amount, $request->installment, $brand, $rates);
        $success = ($rates['status'] ?? '') === 'success';
        if (!$success) {
            throw new QueryException(PayTrJson::stringOrNull($rates['err_msg'] ?? null) ?: 'PayTR installment query failed.', $rates);
        }

        return new InstallmentQueryResponse(
            success: true,
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: $vftAmount,
            currency: ($paytrCurrency = PayTrCurrency::tryFromRequest($request->currency)) !== null ? $paytrCurrency->value : $request->currency,
            transactionId: PayTrJson::stringOrNull($rates['request_id'] ?? null),
            resultCode: 'success',
            resultDetail: 'success',
            raw: ['bin' => $binRaw, 'rates' => $rates, 'brand' => $brand],
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    public function webhookAcknowledgement(bool $handled = true): string
    {
        return $handled ? 'OK' : '';
    }

    public function webhookAcknowledgementContentType(): string
    {
        return 'text/plain';
    }

    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        $bin = preg_replace('/\D+/', '', $binNumber) ?? $binNumber;
        $bin = substr($bin, 0, 8);
        if (strlen($bin) < 6) {
            throw new QueryException('PayTR BIN number must be 6 or 8 digits.');
        }

        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/api/bin-detail', [
            'merchant_id' => $this->merchantId,
            'bin_number' => $bin,
            'paytr_token' => $this->hash->token($bin . $this->merchantId, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') === 'error') {
            throw new QueryException((string) ($raw['err_msg'] ?? 'PayTR BIN query failed.'), $raw);
        }

        return $raw;
    }

    public function installmentRates(?string $requestId = null): array
    {
        $requestId = trim((string) ($requestId ?? ''));
        if ($requestId === '') {
            $requestId = substr((string) time() . bin2hex(random_bytes(4)), 0, 32);
        }
        $fields = [
            'merchant_id' => $this->merchantId,
            'request_id' => $requestId,
            'paytr_token' => $this->hash->token($this->merchantId . $requestId, $this->merchantSalt, $this->merchantKey),
        ];
        if (!empty($this->config['single_ratio'])) {
            $fields['single_ratio'] = '1';
        }
        if (!empty($this->config['abroad_ratio'])) {
            $fields['abroad_ratio'] = '1';
        }

        return PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/taksit-oranlari', $fields));
    }

    public function createLink(array $payload): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $price = $payload['price'] ?? $payload['amount'] ?? null;
        if ($name === '' || $price === null || $price === '') {
            throw new PaymentException('PayTR link requires name and price.');
        }
        $priceValue = is_int($price) ? (string) $price : (string) (int) $price;
        $currency = PayTrJson::currency((string) ($payload['currency'] ?? $payload['currencyCode'] ?? 'TRY'));
        $maxInstallment = (string) ($payload['max_installment'] ?? $payload['maxInstallment'] ?? '12');
        $linkType = strtolower((string) ($payload['link_type'] ?? $payload['linkType'] ?? 'product'));
        $lang = strtolower((string) ($payload['lang'] ?? $this->lang()));
        $plain = $name . $priceValue . $currency . $maxInstallment . $linkType . $lang;
        $fields = [
            'merchant_id' => $this->merchantId,
            'name' => $name,
            'price' => $priceValue,
            'currency' => $currency,
            'max_installment' => $maxInstallment,
            'link_type' => $linkType,
            'lang' => $lang,
            'debug_on' => $this->testMode ? '1' : '0',
        ];
        if ($linkType === 'product') {
            $minCount = (string) ($payload['min_count'] ?? $payload['minCount'] ?? '1');
            $fields['min_count'] = $minCount;
            $plain .= $minCount;
            if (isset($payload['max_count']) || isset($payload['maxCount'])) {
                $fields['max_count'] = (string) ($payload['max_count'] ?? $payload['maxCount']);
            }
        } elseif ($linkType === 'collection') {
            $email = trim((string) ($payload['email'] ?? ''));
            if ($email === '') {
                throw new PaymentException('PayTR collection link requires email.');
            }
            $fields['email'] = $email;
            $plain .= $email;
        } elseif ($linkType === 'flex' && isset($payload['flex_max_price'])) {
            $fields['flex_max_price'] = (string) $payload['flex_max_price'];
        }
        foreach (['expiry_date', 'callback_link', 'callback_id', 'get_qr', 'pft'] as $optional) {
            if (isset($payload[$optional]) && (string) $payload[$optional] !== '') {
                $fields[$optional] = (string) $payload[$optional];
            }
        }
        $fields['paytr_token'] = $this->hash->token($plain, $this->merchantSalt, $this->merchantKey);
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/api/link/create', $fields));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['reason'] ?? $raw['err_msg'] ?? 'PayTR link create failed.'), $raw);
        }

        return $raw;
    }

    public function deleteLink(string $token): array
    {
        $id = trim($token);
        if ($id === '') {
            throw new PaymentException('PayTR link id is required.');
        }
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/api/link/delete', [
            'merchant_id' => $this->merchantId,
            'id' => $id,
            'debug_on' => $this->testMode ? '1' : '0',
            'paytr_token' => $this->hash->token($id . $this->merchantId, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['reason'] ?? $raw['err_msg'] ?? 'PayTR link delete failed.'), $raw);
        }

        return $raw;
    }

    public function sendLinkSms(string $id, string $cellPhone): array
    {
        $id = trim($id);
        $cellPhone = trim($cellPhone);
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/api/link/send-sms', [
            'merchant_id' => $this->merchantId,
            'id' => $id,
            'cell_phone' => $cellPhone,
            'debug_on' => $this->testMode ? '1' : '0',
            'paytr_token' => $this->hash->token($id . $this->merchantId . $cellPhone, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['reason'] ?? $raw['err_msg'] ?? 'PayTR link SMS failed.'), $raw);
        }

        return $raw;
    }

    public function sendLinkEmail(string $id, string $email): array
    {
        $id = trim($id);
        $email = trim($email);
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/api/link/send-email', [
            'merchant_id' => $this->merchantId,
            'id' => $id,
            'email' => $email,
            'debug_on' => $this->testMode ? '1' : '0',
            'paytr_token' => $this->hash->token($id . $this->merchantId . $email, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['reason'] ?? $raw['err_msg'] ?? 'PayTR link email failed.'), $raw);
        }

        return $raw;
    }

    public function verifyLinkCallback(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $payload = $request->payload;
        $id = trim((string) ($payload['id'] ?? $payload['callback_id'] ?? ''));
        $merchantOid = trim((string) ($payload['merchant_oid'] ?? $request->orderId));
        $expected = $this->hash->linkCallback(
            $id,
            $merchantOid,
            (string) ($payload['status'] ?? ''),
            (string) ($payload['total_amount'] ?? ''),
            $this->merchantSalt,
            $this->merchantKey,
        );
        if (!$this->hash->verify((string) ($payload['hash'] ?? ''), $expected)) {
            throw new VerificationException('PayTR link callback hash is invalid.', $payload);
        }
        $success = ($payload['status'] ?? '') === 'success';

        return new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: $merchantOid !== '' ? $merchantOid : $request->orderId,
            orderId: $request->orderId,
            authCode: null,
            rrn: null,
            resultCode: PayTrJson::stringOrNull($payload['status'] ?? null),
            resultDetail: PayTrJson::stringOrNull($payload['status'] ?? null),
            raw: $payload,
        );
    }

    public function transactionHistory(string $startDate, string $endDate): array
    {
        return PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/rapor/islem-dokumu', [
            'merchant_id' => $this->merchantId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'paytr_token' => $this->hash->token($this->merchantId . $startDate . $endDate, $this->merchantSalt, $this->merchantKey),
        ]));
    }

    public function platformTransfer(array $payload): array
    {
        $merchantOid = trim((string) ($payload['merchant_oid'] ?? $payload['orderId'] ?? ''));
        $transId = trim((string) ($payload['trans_id'] ?? $payload['transId'] ?? ''));
        $submerchantAmount = (string) ($payload['submerchant_amount'] ?? $payload['submerchantAmount'] ?? '');
        $totalAmount = (string) ($payload['total_amount'] ?? $payload['totalAmount'] ?? '');
        $transferName = trim((string) ($payload['transfer_name'] ?? $payload['transferName'] ?? ''));
        $transferIban = strtoupper(str_replace(' ', '', (string) ($payload['transfer_iban'] ?? $payload['transferIban'] ?? '')));
        if ($merchantOid === '' || $transId === '' || $submerchantAmount === '' || $totalAmount === '' || $transferName === '' || $transferIban === '') {
            throw new PaymentException('PayTR platform transfer requires merchant_oid, trans_id, amounts, transfer_name and transfer_iban.');
        }
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/platform/transfer', [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $merchantOid,
            'trans_id' => $transId,
            'submerchant_amount' => $submerchantAmount,
            'total_amount' => $totalAmount,
            'transfer_name' => $transferName,
            'transfer_iban' => $transferIban,
            'paytr_token' => $this->hash->token(
                $this->merchantId . $merchantOid . $transId . $submerchantAmount . $totalAmount . $transferName . $transferIban,
                $this->merchantSalt,
                $this->merchantKey,
            ),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['err_msg'] ?? $raw['reason'] ?? 'PayTR platform transfer failed.'), $raw);
        }

        return $raw;
    }

    public function returnedTransfers(string $startDate, string $endDate, bool $dummy = false): array
    {
        $fields = [
            'merchant_id' => $this->merchantId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'paytr_token' => $this->hash->token($this->merchantId . $startDate . $endDate, $this->merchantSalt, $this->merchantKey),
        ];
        if ($dummy) {
            $fields['dummy'] = '1';
        }

        return PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/geri-donen-transfer', $fields));
    }

    public function sendReturnedFromAccount(string $transId, array|string $transInfo): array
    {
        $transId = trim($transId);
        $info = is_array($transInfo) ? json_encode($transInfo, JSON_THROW_ON_ERROR) : $transInfo;
        $raw = PayTrJson::decode($this->http->postForm($this->endpoint('api') . '/odeme/hesaptan-gonder', [
            'merchant_id' => $this->merchantId,
            'trans_id' => $transId,
            'trans_info' => $info,
            'paytr_token' => $this->hash->token($this->merchantId . $transId, $this->merchantSalt, $this->merchantKey),
        ]));
        if (($raw['status'] ?? '') !== 'success') {
            throw new PaymentException((string) ($raw['err_msg'] ?? $raw['reason'] ?? 'PayTR returned transfer send failed.'), $raw);
        }

        return $raw;
    }

    private function payStoredCard(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $utoken = trim((string) $request->customerNumber);
        $ctoken = trim((string) $request->panCode);
        if (!empty($this->config['allow_non_secure'])) {
            $fields = $this->directFields(
                new ThreeDFormRequest(
                    amount: $request->amount,
                    card: $request->card ?? new Card('0000000000000000', '12', '2030', null, 'Card Holder'),
                    successUrl: (string) ($this->config['success_url'] ?? 'https://merchant.example/ok'),
                    failureUrl: (string) ($this->config['error_url'] ?? 'https://merchant.example/fail'),
                    currency: $request->currency,
                    order: new Order($orderId),
                    installment: $request->installment,
                    clientIp: $request->clientIp,
                ),
                $orderId,
                true,
                $utoken,
                $ctoken,
                true,
            );

            return $this->postDirect($fields, $orderId, $request->installment);
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('PayTR stored card pay() requires allow_non_secure or config success_url and error_url.');
        }
        $form = $this->createStoredCardThreeDForm(
            new PaymentFormRequest(
                amount: $request->amount,
                order: new Order($orderId),
                successUrl: $successUrl,
                errorUrl: $errorUrl,
                currency: $request->currency,
                clientIp: $request->clientIp,
                customerEmail: $request->customer?->email,
            ),
            $utoken,
            $ctoken,
            $request->card?->cvv,
            $request->installment,
        );

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'PayTR stored card 3D form is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->acsUrl,
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $orderId,
            ],
            installment: max(1, $request->installment),
        );
    }

    private function nonSecure(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $card = $request->card;
        if ($card === null) {
            throw new PaymentException('PayTR non-secure sale requires card.');
        }

        $fields = $this->directFields(new ThreeDFormRequest(
            amount: $request->amount,
            card: $card,
            successUrl: (string) ($this->config['success_url'] ?? 'https://merchant.example/ok'),
            failureUrl: (string) ($this->config['error_url'] ?? 'https://merchant.example/fail'),
            currency: $request->currency,
            order: new Order($orderId),
            installment: $request->installment,
            clientIp: $request->clientIp,
        ), $orderId, true);

        return $this->postDirect($fields, $orderId, $request->installment);
    }

    /**
     * @param array<string, string> $fields
     */
    private function postDirect(array $fields, string $orderId, int $installment): PaymentResponse
    {
        $raw = PayTrJson::decodeObject($this->http->postForm($this->endpoint('direct'), $fields));
        $status = (string) ($raw['status'] ?? '');
        if ($status === 'wait_callback') {
            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Pending,
                transactionId: PayTrJson::stringOrNull($raw['merchant_oid'] ?? null) ?? $orderId,
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: 'wait_callback',
                resultDetail: PayTrJson::stringOrNull($raw['msg'] ?? $raw['reason'] ?? null) ?? 'PayTR payment is waiting for callback.',
                raw: $raw,
                installment: max(1, $installment),
            );
        }

        $success = $status === 'success';
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: PayTrJson::stringOrNull($raw['merchant_oid'] ?? null) ?? $orderId,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: PayTrJson::stringOrNull($raw['status'] ?? $raw['failed_reason_code'] ?? null),
            resultDetail: PayTrJson::stringOrNull($raw['failed_reason_msg'] ?? $raw['reason'] ?? $raw['msg'] ?? $raw['status'] ?? null),
            raw: $raw,
            installment: max(1, $installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayTR non-secure sale failed.', $raw);
        }

        return $response;
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private function refundAmount(string $orderId, int $amount, string $class): RefundResponse
    {
        $returnAmount = Currency::toDecimal($amount);
        $raw = PayTrJson::decodeObject($this->http->postForm($this->endpoint('api') . '/odeme/iade', [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $orderId,
            'return_amount' => $returnAmount,
            'paytr_token' => $this->hash->refundToken($this->merchantId, $orderId, $returnAmount, $this->merchantSalt, $this->merchantKey),
        ]));
        $success = ($raw['status'] ?? '') === 'success';
        $response = new $class(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: $orderId,
            orderId: $orderId,
            authCode: null,
            rrn: PayTrJson::stringOrNull($raw['reference_no'] ?? null),
            resultCode: PayTrJson::stringOrNull($raw['status'] ?? $raw['err_no'] ?? null),
            resultDetail: PayTrJson::stringOrNull($raw['err_msg'] ?? $raw['status'] ?? null),
            raw: $raw,
        );
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayTR refund failed.', $raw);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function statusQuery(QueryRequest $request): array
    {
        $orderId = trim((string) ($request->orderId ?? $request->transactionId));
        if ($orderId === '') {
            throw new QueryException('orderId is required for PayTR query.');
        }

        $body = $this->http->postForm($this->endpoint('api') . '/odeme/durum-sorgu', [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $orderId,
            'paytr_token' => $this->hash->statusToken($this->merchantId, $orderId, $this->merchantSalt, $this->merchantKey),
        ]);
        $raw = PayTrJson::decode($body);
        if ($raw === [] || str_starts_with(ltrim($body), '[')) {
            throw new QueryException('PayTR query response is unreadable; the result is uncertain.', ['_body' => true]);
        }

        return $raw;
    }

    /**
     * @param array<string, mixed>|null $buyer
     * @param array<string, mixed>|null $billing
     * @param list<array<string, mixed>>|null $basketItems
     * @return array<string, string>
     */
    private function iframeFields(
        string $orderId,
        int $amount,
        string $currency,
        string $successUrl,
        string $errorUrl,
        string $clientIp,
        ?string $email,
        ?array $buyer,
        ?array $billing,
        ?array $basketItems,
    ): array {
        $this->assertHttpsUrl($successUrl, 'successUrl');
        $this->assertHttpsUrl($errorUrl, 'errorUrl');
        PayTrJson::currency($currency);
        $email = $this->buyerValue($email, $buyer, 'email', 'email', 'customer@example.com');
        $basket = PayTrJson::basket($basketItems, $orderId, $amount);
        $currencyCode = PayTrJson::currency($currency);
        $testMode = $this->testMode ? '1' : '0';
        [$noInstallment, $maxInstallment] = $this->iframeInstallments();
        $paymentAmount = (string) $amount;

        return [
            'merchant_id' => $this->merchantId,
            'user_ip' => $clientIp,
            'merchant_oid' => $orderId,
            'email' => $email,
            'payment_amount' => $paymentAmount,
            'paytr_token' => $this->hash->iframeToken(
                $this->merchantId,
                $clientIp,
                $orderId,
                $email,
                $paymentAmount,
                $basket,
                $noInstallment,
                $maxInstallment,
                $currencyCode,
                $testMode,
                $this->merchantSalt,
                $this->merchantKey,
            ),
            'user_basket' => $basket,
            'debug_on' => $this->testMode ? '1' : '0',
            'no_installment' => $noInstallment,
            'max_installment' => $maxInstallment,
            'user_name' => $this->buyerValue(null, $buyer, 'name', 'user_name', 'Card Holder'),
            'user_address' => $this->buyerValue(null, $billing, 'address', 'user_address', 'Address'),
            'user_phone' => $this->buyerValue(null, $buyer, 'gsm_number', 'user_phone', '5555555555'),
            'merchant_ok_url' => $successUrl,
            'merchant_fail_url' => $errorUrl,
            'timeout_limit' => $this->timeoutLimit(),
            'currency' => $currencyCode,
            'test_mode' => $testMode,
            'lang' => $this->lang(),
        ];
    }

    /**
     * @param list<array<string, mixed>>|null $basketItems
     * @return array<string, string>
     */
    private function directFields(
        ThreeDFormRequest $request,
        string $orderId,
        bool $nonSecure,
        ?string $utoken = null,
        ?string $ctoken = null,
        bool $storedCard = false,
        ?string $email = null,
        ?array $basketItems = null,
    ): array {
        $card = $request->card;
        $email = $this->buyerValue($email, null, 'email', 'email', 'customer@example.com');
        $amount = Currency::toDecimal($request->amount);
        $currency = PayTrJson::currency($request->currency);
        $installment = PayTrJson::installment($request->installment);
        $testMode = $this->testMode ? '1' : '0';
        $non3d = $nonSecure ? '1' : '0';
        $clientIp = $request->clientIp ?? $this->clientIp;
        $paymentType = strtolower((string) ($this->config['payment_type'] ?? 'card')) ?: 'card';
        $utoken = trim((string) ($utoken ?? $this->config['utoken'] ?? ''));
        $ctoken = trim((string) ($ctoken ?? $this->config['ctoken'] ?? ''));
        $fields = [
            'merchant_id' => $this->merchantId,
            'user_ip' => $clientIp,
            'merchant_oid' => $orderId,
            'email' => $email,
            'payment_type' => $paymentType,
            'payment_amount' => $amount,
            'currency' => $currency,
            'test_mode' => $testMode,
            'non_3d' => $non3d,
            'merchant_ok_url' => $request->successUrl,
            'merchant_fail_url' => $request->failureUrl,
            'user_name' => (string) ($this->config['user_name'] ?? $card->holderName ?? 'Card Holder'),
            'user_address' => (string) ($this->config['user_address'] ?? 'Address'),
            'user_phone' => (string) ($this->config['user_phone'] ?? '5555555555'),
            'user_basket' => PayTrJson::directBasket($basketItems, $orderId, $request->amount),
            'debug_on' => $this->testMode ? '1' : '0',
            'client_lang' => $this->lang(),
            'timeout_limit' => $this->timeoutLimit(),
            'installment_count' => $installment,
        ];
        $cardType = trim((string) ($this->config['card_type'] ?? ''));
        if ($cardType !== '') {
            $fields['card_type'] = $cardType;
        }
        if ($nonSecure) {
            $fields['sync_mode'] = '1';
            if ($this->testMode && !empty($this->config['non3d_test_failed'])) {
                $fields['non3d_test_failed'] = '1';
            }
        }
        if ($storedCard) {
            $fields['utoken'] = $utoken;
            $fields['ctoken'] = $ctoken;
            if ($card->cvv !== null && $card->cvv !== '') {
                $fields['cvv'] = $card->cvv;
            }
            if ($request->isRecurring || !empty($this->config['recurring'])) {
                $fields['recurring'] = '1';
            }
        } else {
            $fields['cc_owner'] = (string) ($card->holderName ?? 'Card Holder');
            $fields['card_number'] = preg_replace('/\D+/', '', $card->number) ?? $card->number;
            $fields['expiry_month'] = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
            $fields['expiry_year'] = substr($card->expiryYyMm(), 0, 2);
            $fields['cvv'] = (string) ($card->cvv ?? '');
            if (!empty($this->config['store_card'])) {
                $fields['store_card'] = '1';
                if ($utoken !== '') {
                    $fields['utoken'] = $utoken;
                }
            }
        }
        $fields['paytr_token'] = $this->hash->directToken(
            $this->merchantId,
            $clientIp,
            $orderId,
            $email,
            $amount,
            $paymentType,
            $installment,
            $currency,
            $testMode,
            $non3d,
            $this->merchantSalt,
            $this->merchantKey,
        );

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function requestToken(array $fields): array
    {
        $raw = PayTrJson::decodeObject($this->http->postForm($this->endpoint('api') . '/odeme/api/get-token', $fields));
        if (($raw['status'] ?? '') !== 'success' || trim((string) ($raw['token'] ?? '')) === '') {
            throw new PaymentException((string) ($raw['reason'] ?? 'PayTR iFrame token request failed.'), $raw);
        }

        return $raw;
    }

    private function iframeHtml(string $action): string
    {
        $src = htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<script src="https://www.paytr.com/js/iframeResizer.min.js"></script>'
            . '<iframe src="' . $src . '" id="paytriframe" frameborder="0" scrolling="no" style="width:100%;min-height:600px;"></iframe>'
            . '<script>iFrameResize({},\'#paytriframe\');</script>';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function iframeInstallments(): array
    {
        $noInstallment = array_key_exists('no_installment', $this->config)
            ? (!empty($this->config['no_installment']) ? '1' : '0')
            : '0';
        $maxInstallment = array_key_exists('max_installment', $this->config)
            ? (string) ((int) $this->config['max_installment'])
            : '0';

        return [$noInstallment, $maxInstallment];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assertCallback(array $payload, string $orderId): void
    {
        $merchantOid = trim((string) ($payload['merchant_oid'] ?? ''));
        if ($merchantOid !== '' && $merchantOid !== $orderId) {
            throw new VerificationException('PayTR callback merchant_oid does not match.', $payload);
        }

        $expected = $this->hash->callback(
            $merchantOid !== '' ? $merchantOid : $orderId,
            (string) ($payload['status'] ?? ''),
            (string) ($payload['total_amount'] ?? ''),
            $this->merchantSalt,
            $this->merchantKey,
        );
        if (!$this->hash->verify((string) ($payload['hash'] ?? ''), $expected)) {
            throw new VerificationException('PayTR callback hash is invalid.', $payload);
        }
    }

    private function paymentFromQuery(QueryResponse $query, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: $query->success,
            status: $query->success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: $orderId,
            orderId: $orderId,
            authCode: PayTrJson::stringOrNull($query->raw['auth_code'] ?? null),
            rrn: null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
        );
    }

    /**
     * @param array<mixed> $raw
     * @return list<array<string, mixed>>
     */
    private function cardRows(array $raw): array
    {
        if (array_is_list($raw)) {
            $rows = [];
            foreach ($raw as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            return $rows;
        }

        $rows = [];
        foreach ($raw as $key => $row) {
            if (is_array($row) && (is_int($key) || ctype_digit((string) $key))) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $rates
     */
    private function installmentTotal(int $amount, int $installment, string $brand, array $rates): ?int
    {
        if ($installment <= 1) {
            return $amount;
        }
        $oranlar = $rates['oranlar'] ?? [];
        if (!is_array($oranlar) || $brand === '' || $brand === 'none') {
            return null;
        }
        $family = $oranlar[$brand] ?? $oranlar[strtolower($brand)] ?? null;
        if (!is_array($family)) {
            return null;
        }
        $rate = $family['taksit_' . $installment] ?? $family[(string) $installment] ?? $family[$installment] ?? null;
        if ($rate === null || !is_numeric($rate)) {
            return null;
        }

        return (int) round($amount * (1 + ((float) $rate / 100)));
    }

    private function binNumber(Card $card): string
    {
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';

        return substr($pan, 0, 8);
    }

    /**
     * @param array<string, mixed>|null $source
     */
    private function buyerValue(?string $direct, ?array $source, string $sourceKey, string $configKey, string $fallback): string
    {
        $value = trim((string) ($direct ?? ''));
        if ($value !== '') {
            return $value;
        }
        $value = trim((string) ($source[$sourceKey] ?? ''));
        if ($value !== '') {
            return $value;
        }
        $value = trim((string) ($this->config[$configKey] ?? ''));

        return $value !== '' ? $value : $fallback;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));
        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
            $endpoints['iframe'] = rtrim($apiBase, '/') . '/odeme/guvenli';
            $endpoints['direct'] = rtrim($apiBase, '/') . '/odeme';
        }
        foreach (['api', 'iframe', 'direct'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function endpoint(string $key): string
    {
        return (string) ($this->endpoints[$key] ?? '');
    }

    private function timeoutLimit(): string
    {
        $value = (int) ($this->config['timeout_limit'] ?? 30);

        return (string) ($value > 0 ? $value : 30);
    }

    private function lang(): string
    {
        return strtolower((string) ($this->config['lang'] ?? 'tr')) ?: 'tr';
    }

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('PayTR config [' . $keys[0] . '] is required.');
    }

    private function assertNonSecure(): void
    {
        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('PayTR non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('PayTR endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("PayTR {$field} must use HTTPS.");
        }
    }
}
