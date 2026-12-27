<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsBinQuery;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRecurring;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Garanti\Requests\ApiRequest as GarantiApiRequest;
use OmniPayment\Gateways\Garanti\Requests\CallbackRequest as GarantiCallbackRequest;
use OmniPayment\Gateways\Garanti\Requests\PaymentFormRequest as GarantiPaymentFormRequest;
use OmniPayment\Gateways\Garanti\Responses\ApiResponse as GarantiApiResponse;
use OmniPayment\Gateways\Garanti\Responses\CallbackResponse as GarantiCallbackResponse;
use OmniPayment\Gateways\Garanti\Responses\PaymentFormResponse as GarantiPaymentFormResponse;
use OmniPayment\Gateways\Garanti\Responses\QueryResponse as GarantiQueryResponse;
use OmniPayment\Gateways\Garanti\Support\GarantiXml;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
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
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RecurringQueryResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\GarantiHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class GarantiGateway implements PaymentGatewayInterface, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture, SupportsRecurring, SupportsBinQuery
{
    private HttpClient $http;

    private GarantiHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $terminalId;

    private string $password;

    private string $refundPassword;

    private string $storeKey;

    private string $provUser;

    private string $refundUser;

    private string $userId;

    private string $companyName;

    private string $lang;

    private string $clientIp;

    private bool $testMode;

    private bool $secure3d;

    private string $secureType;

    private ?string $subMerchantId;

    private string $subMerchantPath;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantId = $this->required('merchant_id', 'merchantId');
        $this->terminalId = $this->required('terminal_id', 'terminalId');
        $this->password = $this->requiredPassword();
        $this->storeKey = $this->required('store_key', 'storeKey');
        $refundPassword = trim((string) ($this->config['refund_password'] ?? $this->config['refundPassword'] ?? ''));
        $this->refundPassword = $refundPassword !== '' ? $refundPassword : $this->password;
        $this->provUser = trim((string) ($this->config['prov_user'] ?? $this->config['provUser'] ?? 'PROVAUT')) ?: 'PROVAUT';
        $this->refundUser = trim((string) ($this->config['refund_user'] ?? $this->config['refundUser'] ?? 'PROVRFN')) ?: 'PROVRFN';
        $this->userId = trim((string) ($this->config['user_id'] ?? $this->config['userId'] ?? 'GARANTI')) ?: 'GARANTI';
        $this->companyName = trim((string) ($this->config['company_name'] ?? $this->config['companyName'] ?? ''));
        $this->lang = strtoupper(trim((string) ($this->config['lang'] ?? 'TR'))) ?: 'TR';
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? $this->config['clientIp'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $this->testMode = !empty($this->config['test_mode']);
        $this->secure3d = !array_key_exists('secure_3d', $this->config) || !empty($this->config['secure_3d']);
        $this->secureType = $this->normalizeSecureType(
            (string) ($this->config['secure_type'] ?? $this->config['store_type'] ?? '3D_OOS_PAY'),
        );
        $subMerchantId = trim((string) ($this->config['sub_merchant_id'] ?? $this->config['subMerchantId'] ?? ''));
        $this->subMerchantId = $subMerchantId !== '' ? $subMerchantId : null;
        $this->subMerchantPath = trim((string) ($this->config['sub_merchant_id_path'] ?? $this->config['subMerchantIdPath'] ?? 'Terminal.SubMerchantID')) ?: 'Terminal.SubMerchantID';

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = $this->testMode ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new GarantiHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'garanti';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->confirmProvisioned($request->order?->id, $request->amount, $request->installment);
        }

        if ($request->card !== null) {
            if ($this->allowsNonSecure()) {
                return $this->apiSale('sales', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment, $request->clientIp);
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->installment,
                'sales',
                $request->card,
                $request->clientIp,
                $request->customer?->email,
            );

            return $this->pendingForm($form, $request->installment, 'Garanti 3D form is ready; collection completes after callback verification.');
        }

        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'sales',
            $request->clientIp,
            $request->customer?->email,
        );

        return $this->pendingForm($form, $request->installment, 'Garanti 3D Ortak Ödeme form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($request->order?->id, $request->amount, $request->installment));
        }

        if ($request->card !== null) {
            if ($this->allowsNonSecure()) {
                return $this->asPreAuth($this->apiSale('preauth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment, $request->clientIp));
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->installment,
                'preauth',
                $request->card,
                $request->clientIp,
                $request->customer?->email,
            );
            $pending = $this->pendingForm($form, $request->installment, 'Garanti 3D PreAuth form is ready; authorization completes after callback verification.');

            return $this->asPreAuth($pending);
        }

        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'preauth',
            $request->clientIp,
            $request->customer?->email,
        );
        $pending = $this->pendingForm($form, $request->installment, 'Garanti PreAuth form is ready; authorization completes after callback verification.');

        return $this->asPreAuth($pending);
    }

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'sales'): PaymentFormResponse
    {
        return $this->buildForm(
            $request,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
            $this->secure3d ? '3D_OOS_PAY' : 'OOS_PAY',
            null,
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Garanti 3D form.');
        }

        $form = $this->buildForm(
            new PaymentFormRequest(
                amount: $request->amount,
                order: new Order($orderId),
                successUrl: $request->successUrl,
                errorUrl: $request->failureUrl,
                currency: $request->currency,
                clientIp: $request->clientIp,
            ),
            $request->installment,
            'sales',
            $this->threeDSecureType(),
            $request->card,
        );

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'pending',
            acsUrl: $form->action,
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $orderId,
            html: $form->html,
            fields: $form->fields,
            raw: [
                'action' => $form->action,
                'fields' => GarantiXml::sanitize($form->fields),
                'orderId' => $orderId,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $orderId = trim($request->verifyEnrollmentRequestId);
        if ($orderId === '') {
            throw new VerificationException('verifyEnrollmentRequestId is required for Garanti 3D verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for Garanti 3D verification.');
        }

        GarantiPaymentFormRequest::assertCurrency($request->currency);

        $callback = GarantiCallbackRequest::fromVerifyRequest(new PaymentFormVerifyRequest(
            payload: $request->payload,
            orderId: $orderId,
            amount: $request->amount,
            currency: $request->currency,
        ));
        $callback->assertVerified(
            $this->storeKey,
            $this->merchantId,
            $this->terminalId,
            $orderId,
            $request->amount,
            $this->hash,
        );

        if ($this->isPayModelCallback($callback)) {
            return $this->verifyPayModel($callback, $orderId, $request);
        }

        return $this->verifyClassic($callback, $orderId, $request);
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));

            return GarantiCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = GarantiCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified(
            $this->storeKey,
            $this->merchantId,
            $this->terminalId,
            trim($request->orderId),
            $request->amount,
            $this->hash,
        );

        if ($callback->isClassicThreeD() || ($this->secureType === '3D' && $callback->isThreeDAuthenticated() && !$callback->isApproved($this->secure3d))) {
            return $this->provisionHostCallback($callback, $request);
        }

        if (!$callback->isApproved($this->secure3d)) {
            return GarantiCallbackResponse::failed($callback, trim($request->orderId));
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Garanti query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return GarantiCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $amount = $request->amount !== null && $request->amount > 0 ? $request->amount : 100;
        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postApi(
            GarantiApiRequest::query($amount, $currency),
            $orderId,
            $this->provUser,
            $this->password,
            $this->clientIp,
        );

        if (!GarantiXml::isReadable($raw)) {
            throw new QueryException('Garanti query response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = GarantiQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('Garanti query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Garanti query failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for Garanti queryDetailed.');
        }

        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postApi(
            GarantiApiRequest::history(100, $currency),
            $orderId,
            $this->provUser,
            $this->password,
            $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new QueryException('Garanti order history response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiQueryResponse::fromHistory($raw, $orderId);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'Garanti order history failed.', $raw);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        $bin = preg_replace('/\D+/', '', $binNumber) ?? $binNumber;
        $bin = substr($bin, 0, 8);
        if (strlen($bin) < 6) {
            throw new QueryException('Garanti BIN number must be 6 or 8 digits.');
        }

        $orderId = trim((string) $conversationId);
        if ($orderId === '') {
            $orderId = 'BIN' . $bin;
        }

        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postApi(
            GarantiApiRequest::bin($bin, $currency),
            $orderId,
            $this->provUser,
            $this->password,
            $this->clientIp,
            version: 'v0.1',
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new QueryException('Garanti BIN response is unreadable; the result is uncertain.', $raw);
        }
        if (!GarantiXml::isSuccessful($raw)) {
            throw new QueryException(GarantiXml::responseMessage($raw) ?: 'Garanti BIN query failed.', $raw);
        }

        return GarantiQueryResponse::fromBin($raw, $bin);
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        GarantiPaymentFormRequest::assertCurrency($currency);
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $sale = $this->lookupSale($orderId, CancelException::class);
        $raw = $this->postApi(
            GarantiApiRequest::cancel($sale['amount'], $currency, $sale['retref']),
            $orderId,
            $this->refundUser,
            $this->refundPassword,
            $request->clientIp ?? $this->clientIp,
        );

        if (!GarantiXml::isReadable($raw)) {
            throw new CancelException('Garanti cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Garanti cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        GarantiPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $sale = $this->lookupSale($orderId, RefundException::class);
        $amount = $request->amount ?? $sale['amount'];
        if ($amount <= 0) {
            throw new RefundException('Garanti refund amount must be greater than 0.');
        }
        if ($amount !== $sale['amount']) {
            throw new RefundException('Garanti full refund amount must match the remaining sale amount.');
        }

        $raw = $this->postApi(
            GarantiApiRequest::refund($amount, $request->currency, $sale['retref']),
            $orderId,
            $this->refundUser,
            $this->refundPassword,
            $request->clientIp ?? $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new RefundException('Garanti refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Garanti refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        GarantiPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('Garanti refund amount must be greater than 0.');
        }

        $sale = $this->lookupSale($orderId, RefundException::class);
        if ($request->amount >= $sale['amount']) {
            throw new RefundException('Garanti partial refund amount must be less than the remaining sale amount.');
        }

        $raw = $this->postApi(
            GarantiApiRequest::refund($request->amount, $request->currency, $sale['retref']),
            $orderId,
            $this->refundUser,
            $this->refundPassword,
            $request->clientIp ?? $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new RefundException('Garanti refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Garanti partial refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        GarantiPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $sale = $this->lookupSale($orderId, CaptureException::class);
        if ($request->amount < 0) {
            throw new CaptureException('Garanti capture amount must be greater than 0.');
        }
        $amount = $request->amount > 0 ? $request->amount : $sale['amount'];
        $raw = $this->postApi(
            GarantiApiRequest::capture($amount, $request->currency, $sale['retref']),
            $orderId,
            $this->provUser,
            $this->password,
            $request->clientIp ?? $this->clientIp,
        );

        if (!GarantiXml::isReadable($raw)) {
            throw new CaptureException('Garanti capture response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Garanti capture failed.', $raw);
        }

        return $response;
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        if (!$this->allowsNonSecure()) {
            throw new PaymentException('Garanti non-secure recurring is disabled. Set allow_non_secure.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new RecurringException('order.id is required for Garanti recurring.');
        }

        GarantiPaymentFormRequest::assertCurrency($request->currency);
        $card = GarantiApiRequest::card($request->card);
        $raw = $this->postApi(
            GarantiApiRequest::sale('sales', $request->amount, $request->currency, 1),
            $orderId,
            $this->provUser,
            $this->password,
            $request->clientIp ?? $this->clientIp,
            $card['Number'],
            $card,
            GarantiApiRequest::recurring(
                $this->frequencyType($request->frequencyType),
                $request->frequency,
                $request->installmentCount,
                $this->startDate($request->triggerDate),
            ),
        );

        if (!GarantiXml::isReadable($raw)) {
            throw new PaymentException('Garanti recurring response is unreadable; the result is uncertain.', GarantiXml::sanitize($raw));
        }

        $response = GarantiApiResponse::payment($raw, $orderId, 1, false);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Garanti recurring sale failed.', $response->raw);
        }

        return $response;
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $recurringId = trim($request->batchOrderId);
        if ($recurringId === '') {
            throw new RecurringException('batchOrderId is required for Garanti recurring query.');
        }

        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postApi(
            GarantiApiRequest::history(100, $currency),
            $recurringId,
            $this->provUser,
            $this->password,
            $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new RecurringException('Garanti recurring query response is unreadable; the result is uncertain.', $raw);
        }

        $response = GarantiQueryResponse::fromRecurring($raw, $recurringId);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'Garanti recurring query failed.', $raw);
        }

        return $response;
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $recurringId = trim($request->batchOrderId);
        if ($recurringId === '') {
            throw new RecurringException('batchOrderId is required for Garanti recurring update.');
        }

        $status = strtolower(trim((string) $request->status));
        if (!in_array($status, ['cancel', 'cancelled', 'canceled', 'inactive'], true)) {
            throw new RecurringException('Garanti recurring update only cancels remaining payments. Pass status cancel.');
        }

        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $sale = $this->lookupSale($recurringId, RecurringException::class);
        $raw = $this->postApi(
            GarantiApiRequest::recurringVoid($sale['amount'], $currency),
            $recurringId,
            $this->provUser,
            $this->password,
            $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new RecurringException('Garanti recurring cancel response is unreadable; the result is uncertain.', $raw);
        }

        $success = GarantiXml::isSuccessful($raw);
        $response = new RecurringUpdateResponse(
            success: $success,
            resultCode: GarantiXml::responseCode($raw),
            resultDetail: GarantiXml::responseMessage($raw),
            batchOrderId: $recurringId,
            raw: GarantiXml::sanitize($raw),
        );
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'Garanti recurring cancel failed.', $raw);
        }

        return $response;
    }

    private function hostedForm(
        int $amount,
        string $currency,
        ?string $orderId,
        int $installment,
        string $txnType,
        ?string $clientIp,
        ?string $customerEmail,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Garanti pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Garanti pay().');
        }

        return $this->createPaymentForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
            clientIp: $clientIp,
            customerEmail: $customerEmail,
        ), $installment, $txnType);
    }

    private function cardForm(
        int $amount,
        string $currency,
        ?string $orderId,
        int $installment,
        string $txnType,
        Card $card,
        ?string $clientIp,
        ?string $customerEmail,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Garanti pay() requires config success_url and error_url; otherwise use createThreeDForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Garanti pay().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
            clientIp: $clientIp,
            customerEmail: $customerEmail,
        ), $installment, $txnType, $this->threeDSecureType(), $card);
    }

    private function buildForm(
        PaymentFormRequest $request,
        int $installment,
        string $txnType,
        string $secureLevel,
        ?Card $card,
    ): PaymentFormResponse {
        $fields = GarantiPaymentFormRequest::fields(
            $request,
            $this->merchantId,
            $this->terminalId,
            $this->provUser,
            $this->userId,
            $this->password,
            $this->storeKey,
            $this->companyName,
            $this->lang,
            $this->clientIp,
            $installment,
            $txnType,
            $this->testMode,
            $this->secure3d,
            $this->hash,
            $secureLevel,
            $card,
            $this->subMerchantId,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return GarantiPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['orderid'],
            $request->amount,
            $this->formBuilder,
        );
    }

    private function pendingForm(PaymentFormResponse $form, int $installment, string $detail): PaymentResponse
    {
        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: $detail,
            raw: [
                'action' => $form->action,
                'fields' => GarantiXml::sanitize($form->fields),
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
            installment: max(1, $installment),
        );
    }

    private function apiSale(
        string $txnType,
        int $amount,
        string $currency,
        ?string $orderId,
        Card $card,
        int $installment,
        ?string $clientIp,
    ): PaymentResponse {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for Garanti pay().');
        }

        GarantiPaymentFormRequest::assertCurrency($currency);
        $cardFields = GarantiApiRequest::card($card);
        $raw = $this->postApi(
            GarantiApiRequest::sale($txnType, $amount, $currency, $installment),
            $resolved,
            $this->provUser,
            $this->password,
            $clientIp ?? $this->clientIp,
            $cardFields['Number'],
            $cardFields,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new PaymentException('Garanti payment response is unreadable; the result is uncertain.', GarantiXml::sanitize($raw));
        }

        $response = GarantiApiResponse::payment($raw, $resolved, $installment, $txnType === 'preauth');
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Garanti payment failed.', $response->raw);
        }

        return $response;
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for Garanti pay().');
        }

        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'Garanti payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: GarantiQueryResponse::transactionId($query),
            orderId: $resolved,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function provisionHostCallback(GarantiCallbackRequest $callback, PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if (!$callback->isThreeDAuthenticated()) {
            return GarantiCallbackResponse::failed($callback, $orderId);
        }

        $provision = $this->provision($callback, $orderId, $request->amount, $request->currency);
        if (!$provision->success) {
            return GarantiCallbackResponse::failed($callback, $orderId);
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Garanti query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return GarantiCallbackResponse::fromCallback($callback, $orderId, $request->amount, $query);
    }

    private function verifyPayModel(GarantiCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isApproved($this->secure3d)) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: GarantiXml::sanitize($callback->raw),
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Garanti query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        $authorized = $query->status === 'authorized' || $callback->isPreAuth();
        $success = $query->success || $authorized;

        return new VerifyResponse(
            success: $success,
            status: $query->pending ? 'pending' : ($authorized && !$query->success ? 'authorized' : ($success ? 'paid' : 'failed')),
            mdStatus: $callback->mdStatus,
            eci: $callback->eci,
            cavv: $callback->cavv,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => GarantiXml::sanitize($callback->raw),
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function verifyClassic(GarantiCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isThreeDAuthenticated()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: GarantiXml::sanitize($callback->raw),
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        $provision = $this->provision($callback, $orderId, $request->amount, $request->currency);
        if (!$provision->success) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: [
                    'callback' => GarantiXml::sanitize($callback->raw),
                    'provision' => $provision->raw,
                ],
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Garanti query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return new VerifyResponse(
            success: true,
            status: $provision->status === TransactionStatus::Authorized ? 'authorized' : 'paid',
            mdStatus: $callback->mdStatus,
            eci: $callback->eci,
            cavv: $callback->cavv,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => GarantiXml::sanitize($callback->raw),
                'provision' => $provision->raw,
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function provision(GarantiCallbackRequest $callback, string $orderId, int $amount, string $currency): PaymentResponse
    {
        if ($callback->cavv === null || $callback->eci === null || $callback->xid === null || $callback->md === null) {
            throw new VerificationException('Garanti classic 3D callback is missing cavv, eci, xid or md.', GarantiXml::sanitize($callback->raw));
        }

        $raw = $this->postApi(
            GarantiApiRequest::provision(
                $callback->isPreAuth() ? 'preauth' : 'sales',
                $amount,
                $currency,
                $callback->installment,
                $callback->cavv,
                $callback->eci,
                $callback->xid,
                $callback->md,
            ),
            $orderId,
            $this->provUser,
            $this->password,
            $this->clientIp,
        );
        if (!GarantiXml::isReadable($raw)) {
            throw new VerificationException('Garanti 3D provision response is unreadable; the result is uncertain.', GarantiXml::sanitize($raw));
        }

        return GarantiApiResponse::payment($raw, $orderId, $callback->installment, $callback->isPreAuth());
    }

    private function asPreAuth(PaymentResponse $pending): PreAuthResponse
    {
        return new PreAuthResponse(
            success: $pending->success,
            status: $pending->status,
            transactionId: $pending->transactionId,
            orderId: $pending->orderId,
            authCode: $pending->authCode,
            rrn: $pending->rrn,
            resultCode: $pending->resultCode,
            resultDetail: $pending->resultDetail,
            raw: $pending->raw,
            installment: $pending->installment,
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, retref: string}
     */
    private function lookupSale(string $orderId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(orderId: $orderId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'Garanti sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = GarantiQueryResponse::amount($query);
        $retref = GarantiQueryResponse::retrefNum($query);
        if ($amount === null || $amount <= 0) {
            throw new $exception('Garanti sale amount could not be read.', $query->raw);
        }
        if ($retref === null) {
            throw new $exception('Garanti RetrefNum could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'retref' => $retref,
        ];
    }

    /**
     * @param array<string, mixed> $transaction
     * @param array<string, string>|null $card
     * @param array<string, mixed>|null $recurring
     * @return array<string, mixed>
     */
    private function postApi(
        array $transaction,
        string $orderId,
        string $provUser,
        string $password,
        string $clientIp,
        string $cardNumber = '',
        ?array $card = null,
        ?array $recurring = null,
        string $version = '512',
    ): array {
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $xml = GarantiXml::encode(GarantiApiRequest::payload(
            $this->testMode ? 'TEST' : 'PROD',
            $provUser,
            $this->provUser,
            $this->terminalId,
            $this->merchantId,
            $orderId,
            $clientIp !== '' ? $clientIp : $this->clientIp,
            '',
            $transaction,
            $password,
            $this->hash,
            $cardNumber,
            $card,
            $recurring,
            $version,
            $this->subMerchantId,
            $this->subMerchantPath,
        ));

        $rawXml = $this->http->post($url, $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'application/xml, text/xml, */*',
        ]);

        $decoded = GarantiXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $paymentUrl = trim((string) ($this->config['payment_url'] ?? ''));
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));

        if ($paymentUrl !== '') {
            $endpoints['payment'] = $paymentUrl;
        }

        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
        }

        foreach (['payment', 'api'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function required(string $snake, string $camel): string
    {
        $value = trim((string) ($this->config[$snake] ?? $this->config[$camel] ?? ''));
        if ($value === '') {
            throw new GatewayException("Garanti config [{$snake}] is required.");
        }

        return $value;
    }

    private function requiredPassword(): string
    {
        $value = trim((string) ($this->config['password'] ?? $this->config['prov_password'] ?? $this->config['provPassword'] ?? ''));
        if ($value === '') {
            throw new GatewayException('Garanti config [password] is required.');
        }

        return $value;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function orderId(?string $orderId, string $fallback, string $exception): string
    {
        $resolved = trim((string) ($orderId ?? ''));
        if ($resolved !== '') {
            return $resolved;
        }

        $fallback = trim($fallback);
        if ($fallback === '') {
            throw new $exception('orderId is required for Garanti.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Garanti endpoints must use HTTPS.');
        }
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
    }

    private function threeDSecureType(): string
    {
        return $this->secureType === '3D_PAY' ? '3D_PAY' : '3D';
    }

    private function isPayModelCallback(GarantiCallbackRequest $callback): bool
    {
        $level = strtoupper((string) $callback->secureLevel);
        if (in_array($level, ['3D_PAY', '3D_OOS_PAY', 'OOS_PAY'], true)) {
            return true;
        }
        if ($level === '3D') {
            return false;
        }

        return $this->secureType === '3D_PAY' || $callback->isApproved($this->secure3d);
    }

    private function normalizeSecureType(string $value): string
    {
        $normalized = strtoupper(str_replace(['-', ' '], '_', trim($value)));
        $normalized = match ($normalized) {
            '3D_OOS', 'OOS', '3DHOST', '3D_HOST', 'PAY_HOSTING' => '3D_OOS_PAY',
            '3DPAY', '3D_PAY' => '3D_PAY',
            '3DMODEL', '3D_MODEL', 'CLASSIC' => '3D',
            default => $normalized,
        };

        if (!in_array($normalized, ['3D_OOS_PAY', '3D', '3D_PAY'], true)) {
            throw new GatewayException('Garanti secure_type must be 3D_OOS_PAY, 3D or 3D_PAY.');
        }

        return $normalized;
    }

    private function frequencyType(string $value): string
    {
        $cycle = match (strtolower(trim($value))) {
            'd', 'day', 'daily' => 'D',
            'w', 'week', 'weekly' => 'W',
            'm', 'month', 'monthly' => 'M',
            'y', 'year', 'yearly' => 'Y',
            default => null,
        };
        if ($cycle === null) {
            throw new RecurringException('Garanti recurring frequencyType must be Day, Week, Month or Year.');
        }

        return $cycle;
    }

    private function startDate(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) === 8) {
            if (str_contains($value, '.') || str_contains($value, '/')) {
                return substr($digits, 4, 4) . substr($digits, 2, 2) . substr($digits, 0, 2);
            }

            return $digits;
        }

        throw new RecurringException('Garanti recurring triggerDate must be YYYYMMDD or YYYY-MM-DD.');
    }
}
