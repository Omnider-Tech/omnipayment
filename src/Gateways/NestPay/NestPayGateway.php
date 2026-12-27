<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\NestPay;

use OmniPayment\Contracts\PaymentGatewayInterface;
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
use OmniPayment\Gateways\NestPay\Requests\ApiRequest as NestPayApiRequest;
use OmniPayment\Gateways\NestPay\Requests\CallbackRequest as NestPayCallbackRequest;
use OmniPayment\Gateways\NestPay\Requests\PaymentFormRequest as NestPayPaymentFormRequest;
use OmniPayment\Gateways\NestPay\Requests\RecurringRequest as NestPayRecurringRequest;
use OmniPayment\Gateways\NestPay\Responses\ApiResponse as NestPayApiResponse;
use OmniPayment\Gateways\NestPay\Responses\CallbackResponse as NestPayCallbackResponse;
use OmniPayment\Gateways\NestPay\Responses\PaymentFormResponse as NestPayPaymentFormResponse;
use OmniPayment\Gateways\NestPay\Responses\QueryResponse as NestPayQueryResponse;
use OmniPayment\Gateways\NestPay\Support\NestPayXml;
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
use OmniPayment\Support\Hash\NestPayHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class NestPayGateway implements PaymentGatewayInterface, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture, SupportsRecurring
{
    /** @var list<string> */
    private const STORE_TYPES = ['3d', '3d_pay', '3d_pay_hosting', '3d_host', 'pay_hosting'];

    /** @var list<string> */
    private const HOSTING_STORE_TYPES = ['3d_pay_hosting', '3d_host', 'pay_hosting'];

    /** @var list<string> */
    private const PAY_STORE_TYPES = ['3d_pay', '3d_pay_hosting'];

    private HttpClient $http;

    private NestPayHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $clientId;

    private string $storeKey;

    private string $username;

    private string $password;

    private string $storeType;

    private string $lang;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        protected readonly array $config,
        array $options = [],
        private readonly string $bank = 'akbank',
        private readonly string $gatewayName = 'nestpay',
    ) {
        $this->clientId = $this->required('client_id', 'clientId');
        $this->storeKey = $this->required('store_key', 'storeKey');
        $this->username = trim((string) ($this->config['username'] ?? ''));
        $this->password = trim((string) ($this->config['password'] ?? ''));
        $this->storeType = strtolower(trim((string) ($this->config['store_type'] ?? '3d_pay_hosting'))) ?: '3d_pay_hosting';
        $this->lang = strtolower(trim((string) ($this->config['lang'] ?? 'tr'))) ?: 'tr';

        if (!in_array($this->storeType, self::STORE_TYPES, true)) {
            throw new GatewayException('NestPay store_type must be 3d, 3d_pay, 3d_pay_hosting, 3d_host or pay_hosting.');
        }

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog, $mode);
        $this->hash = new NestPayHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return $this->gatewayName;
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->confirmProvisioned($request->order?->id, $request->amount, $request->installment);
        }

        if ($request->card !== null) {
            if ($this->allowsNonSecure()) {
                return $this->apiSale('Auth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment, $request->clientIp);
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->customer?->email,
                $request->installment,
                'Auth',
                $request->card,
                $this->threeDStoreType(),
            );

            return $this->pendingForm($form, $request->installment, 'NestPay 3D form is ready; collection completes after callback verification.');
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->customer?->email, $request->installment, 'Auth');

        return $this->pendingForm($form, $request->installment, 'NestPay 3D Pay Hosting form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            $paid = $this->confirmProvisioned($request->order?->id, $request->amount, $request->installment);

            return $this->asPreAuth($paid);
        }

        if ($request->card !== null) {
            if ($this->allowsNonSecure()) {
                return $this->asPreAuth($this->apiSale('PreAuth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment, $request->clientIp));
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->customer?->email,
                $request->installment,
                'PreAuth',
                $request->card,
                $this->threeDStoreType(),
            );
            $pending = $this->pendingForm($form, $request->installment, 'NestPay 3D PreAuth form is ready; authorization completes after callback verification.');

            return $this->asPreAuth($pending);
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->customer?->email, $request->installment, 'PreAuth');
        $pending = $this->pendingForm($form, $request->installment, 'NestPay PreAuth form is ready; authorization completes after callback verification.');

        return $this->asPreAuth($pending);
    }

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $tranType = 'Auth'): PaymentFormResponse
    {
        return $this->buildForm(
            $request,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $tranType,
            $this->hostedStoreType(),
            null,
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for NestPay 3D form.');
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
            'Auth',
            $this->threeDStoreType(),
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
                'fields' => NestPayXml::sanitize($form->fields),
                'orderId' => $orderId,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $orderId = trim($request->verifyEnrollmentRequestId);
        if ($orderId === '') {
            throw new VerificationException('verifyEnrollmentRequestId is required for NestPay 3D verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for NestPay 3D verification.');
        }

        NestPayPaymentFormRequest::assertCurrency($request->currency);

        $callback = NestPayCallbackRequest::fromPayload($request->payload);
        $callback->assertVerified(
            $this->storeKey,
            $this->clientId,
            $orderId,
            $request->amount,
            $this->hash,
        );

        $storeType = strtolower((string) ($callback->storeType ?: $this->threeDStoreType()));
        if (in_array($storeType, self::PAY_STORE_TYPES, true) || $storeType === 'pay_hosting') {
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

            return NestPayCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = NestPayCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified(
            $this->storeKey,
            $this->clientId,
            trim($request->orderId),
            $request->amount,
            $this->hash,
        );

        $storeType = strtolower((string) ($callback->storeType ?: $this->storeType));
        if (in_array($storeType, ['3d', '3d_host'], true)) {
            return $this->provisionHostCallback($callback, $request);
        }

        if (!$callback->isApproved()) {
            return NestPayCallbackResponse::failed($callback, trim($request->orderId));
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'NestPay query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return NestPayCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postApi(NestPayApiRequest::query($orderId));

        if (!NestPayXml::isReadable($raw) && !NestPayXml::isQueryReadable($raw)) {
            throw new QueryException('NestPay query response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = NestPayQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('NestPay query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'NestPay query failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for NestPay queryDetailed.');
        }

        $raw = $this->postApi(NestPayApiRequest::history($orderId));
        if (!NestPayXml::isReadable($raw) && !NestPayXml::isQueryReadable($raw)) {
            throw new QueryException('NestPay order history response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayQueryResponse::fromHistory($raw, $orderId);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'NestPay order history failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $raw = $this->postApi(NestPayApiRequest::cancel($orderId));

        if (!NestPayXml::isReadable($raw)) {
            throw new CancelException('NestPay cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'NestPay cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        NestPayPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);
        if ($amount <= 0) {
            throw new RefundException('NestPay refund amount must be greater than 0.');
        }

        $raw = $this->postApi(NestPayApiRequest::refund($orderId, $amount, $request->currency));
        if (!NestPayXml::isReadable($raw)) {
            throw new RefundException('NestPay refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'NestPay refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        NestPayPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('NestPay refund amount must be greater than 0.');
        }

        $raw = $this->postApi(NestPayApiRequest::refund($orderId, $request->amount, $request->currency));
        if (!NestPayXml::isReadable($raw)) {
            throw new RefundException('NestPay refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'NestPay partial refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        NestPayPaymentFormRequest::assertCurrency($request->currency);
        if ($request->amount < 0) {
            throw new CaptureException('NestPay capture amount must be greater than 0.');
        }
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $raw = $this->postApi(NestPayApiRequest::capture($orderId, $request->amount > 0 ? $request->amount : null, $request->currency));

        if (!NestPayXml::isReadable($raw)) {
            throw new CaptureException('NestPay capture response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'NestPay capture failed.', $raw);
        }

        return $response;
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        if (!$this->allowsNonSecure()) {
            throw new PaymentException('NestPay non-secure recurring is disabled. Set allow_non_secure.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new RecurringException('order.id is required for NestPay recurring.');
        }

        $raw = $this->postApi(NestPayApiRequest::sale(
            'Auth',
            $orderId,
            $request->amount,
            $request->currency,
            1,
            preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            $this->expires($request->card),
            (string) ($request->card->cvv ?? ''),
            $this->clientIp($request->clientIp),
            $this->apiMode(),
            NestPayRecurringRequest::pbOrder($request),
        ));

        if (!NestPayXml::isReadable($raw)) {
            throw new PaymentException('NestPay recurring response is unreadable; the result is uncertain.', NestPayXml::sanitize($raw));
        }

        $response = NestPayApiResponse::payment($raw, $orderId, 1, false);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'NestPay recurring sale failed.', $response->raw);
        }

        return $response;
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $recurringId = trim($request->batchOrderId);
        if ($recurringId === '') {
            throw new RecurringException('batchOrderId is required for NestPay recurring query.');
        }

        $raw = $this->postApi(NestPayApiRequest::recurringQuery($recurringId));
        if (!NestPayXml::isReadable($raw) && !NestPayXml::isQueryReadable($raw)) {
            throw new RecurringException('NestPay recurring query response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayQueryResponse::fromRecurring($raw, $recurringId);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'NestPay recurring query failed.', $raw);
        }

        return $response;
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $recurringId = trim($request->batchOrderId);
        if ($recurringId === '') {
            throw new RecurringException('batchOrderId is required for NestPay recurring update.');
        }

        $status = strtolower(trim((string) $request->status));
        if (!in_array($status, ['cancel', 'cancelled', 'canceled', 'inactive'], true)) {
            throw new RecurringException('NestPay recurring update only cancels remaining payments. Pass status cancel.');
        }

        $raw = $this->postApi(NestPayApiRequest::recurringCancel($recurringId));
        if (!NestPayXml::isReadable($raw)) {
            throw new RecurringException('NestPay recurring cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = NestPayApiResponse::recurringCancel($raw, $recurringId);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'NestPay recurring cancel failed.', $raw);
        }

        return $response;
    }

    private function provisionHostCallback(NestPayCallbackRequest $callback, PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if ($callback->mdStatus !== '1') {
            return NestPayCallbackResponse::failed($callback, $orderId);
        }

        if ($callback->md === null || $callback->xid === null || $callback->eci === null || $callback->cavv === null) {
            throw new VerificationException('NestPay 3D Host callback is missing md, xid, eci or cavv.', NestPayXml::sanitize($callback->raw));
        }

        $type = $callback->isPreAuth() ? 'PreAuth' : 'Auth';
        $raw = $this->postApi(NestPayApiRequest::provision(
            $type,
            $orderId,
            $request->amount,
            $request->currency,
            $callback->installment,
            $callback->md,
            $callback->xid,
            $callback->eci,
            $callback->cavv,
            $this->clientIp(null),
            $this->apiMode(),
        ));

        if (!NestPayXml::isReadable($raw)) {
            throw new VerificationException('NestPay 3D provision response is unreadable; the result is uncertain.', NestPayXml::sanitize($raw));
        }

        $payment = NestPayApiResponse::payment($raw, $orderId, $callback->installment, $type === 'PreAuth');
        if (!$payment->success) {
            return NestPayCallbackResponse::failed($callback, $orderId);
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'NestPay query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return NestPayCallbackResponse::fromCallback($callback, $orderId, $request->amount, $query);
    }

    private function verifyPayModel(NestPayCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isApproved()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: NestPayXml::sanitize($callback->raw),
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
                $e->getMessage() ?: 'NestPay query did not approve the payment.',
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
                'callback' => NestPayXml::sanitize($callback->raw),
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function verifyClassic(NestPayCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if ($callback->mdStatus !== '1') {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: NestPayXml::sanitize($callback->raw),
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        if ($callback->md === null || $callback->xid === null || $callback->eci === null || $callback->cavv === null) {
            throw new VerificationException('NestPay classic 3D callback is missing md, xid, eci or cavv.', NestPayXml::sanitize($callback->raw));
        }

        $type = $callback->isPreAuth() ? 'PreAuth' : 'Auth';
        $raw = $this->postApi(NestPayApiRequest::provision(
            $type,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment ?? $callback->installment,
            $callback->md,
            $callback->xid,
            $callback->eci,
            $callback->cavv,
            $this->clientIp(null),
            $this->apiMode(),
        ));

        if (!NestPayXml::isReadable($raw)) {
            throw new VerificationException('NestPay 3D provision response is unreadable; the result is uncertain.', NestPayXml::sanitize($raw));
        }

        $payment = NestPayApiResponse::payment($raw, $orderId, $request->installment ?? $callback->installment, $type === 'PreAuth');
        if (!$payment->success) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->mdStatus,
                eci: $callback->eci,
                cavv: $callback->cavv,
                mpiTransactionId: $orderId,
                raw: [
                    'callback' => NestPayXml::sanitize($callback->raw),
                    'provision' => $payment->raw,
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
                $e->getMessage() ?: 'NestPay query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return new VerifyResponse(
            success: true,
            status: $payment->status === TransactionStatus::Authorized ? 'authorized' : 'paid',
            mdStatus: $callback->mdStatus,
            eci: $callback->eci,
            cavv: $callback->cavv,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => NestPayXml::sanitize($callback->raw),
                'provision' => $payment->raw,
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for NestPay pay().');
        }

        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'NestPay payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: NestPayQueryResponse::transactionId($query),
            orderId: $resolved,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function apiSale(
        string $type,
        int $amount,
        string $currency,
        ?string $orderId,
        Card $card,
        int $installment,
        ?string $clientIp,
    ): PaymentResponse {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for NestPay pay().');
        }

        if ($amount <= 0) {
            throw new PaymentException('NestPay amount must be greater than 0.');
        }

        NestPayPaymentFormRequest::assertCurrency($currency);
        $raw = $this->postApi(NestPayApiRequest::sale(
            $type,
            $resolved,
            $amount,
            $currency,
            $installment,
            preg_replace('/\D+/', '', $card->number) ?? $card->number,
            $this->expires($card),
            (string) ($card->cvv ?? ''),
            $this->clientIp($clientIp),
            $this->apiMode(),
        ));

        if (!NestPayXml::isReadable($raw)) {
            throw new PaymentException('NestPay payment response is unreadable; the result is uncertain.', NestPayXml::sanitize($raw));
        }

        $response = NestPayApiResponse::payment($raw, $resolved, $installment, $type === 'PreAuth');
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'NestPay payment failed.', $response->raw);
        }

        return $response;
    }

    private function hostedForm(
        int $amount,
        string $currency,
        ?string $orderId,
        ?string $email,
        int $installment,
        string $tranType,
    ): PaymentFormResponse {
        return $this->cardForm($amount, $currency, $orderId, $email, $installment, $tranType, null, $this->hostedStoreType());
    }

    private function cardForm(
        int $amount,
        string $currency,
        ?string $orderId,
        ?string $email,
        int $installment,
        string $tranType,
        ?Card $card,
        string $storeType,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('NestPay pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for NestPay pay().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
            customerEmail: $email,
        ), $installment, $tranType, $storeType, $card);
    }

    private function buildForm(
        PaymentFormRequest $request,
        int $installment,
        string $tranType,
        string $storeType,
        ?Card $card,
    ): PaymentFormResponse {
        $fields = NestPayPaymentFormRequest::fields(
            $request,
            $this->clientId,
            $this->storeKey,
            $storeType,
            $this->lang,
            $installment,
            $tranType,
            $this->notifyUrl(),
            $this->hash,
            $card,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return NestPayPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['oid'],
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
                'fields' => NestPayXml::sanitize($form->fields),
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
            installment: max(1, $installment),
        );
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

    private function queryAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = NestPayQueryResponse::amount($query);
        if ($amount === null || $amount <= 0) {
            throw new RefundException('NestPay sale amount could not be read for refund.', $query->raw);
        }

        return $amount;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function postApi(array $body): array
    {
        $this->assertApiCredentials();
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $xml = NestPayXml::encode(NestPayApiRequest::payload(
            $this->username,
            $this->password,
            $this->clientId,
            $body,
        ));

        $rawXml = $this->http->post($url, $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'application/xml, text/xml, */*',
        ]);

        $decoded = NestPayXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $catalog
     * @return array<string, string>
     */
    private function resolveEndpoints(array $catalog, string $mode): array
    {
        if ($mode === 'test') {
            $endpoints = $catalog['test'] ?? [];
        } else {
            $endpoints = $catalog['banks'][$this->bank] ?? [];
        }

        $paymentUrl = trim((string) ($this->config['payment_url'] ?? $this->config['endpoint'] ?? ''));
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));

        if ($paymentUrl !== '') {
            $endpoints['payment'] = $paymentUrl;
            if ($apiBase === '') {
                $endpoints['api'] = (string) preg_replace('#/fim/est3dgate$#i', '/fim/api', $paymentUrl);
            }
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
            throw new GatewayException("NestPay config [{$snake}] is required.");
        }

        return $value;
    }

    private function assertApiCredentials(): void
    {
        if ($this->username === '' || $this->password === '') {
            throw new GatewayException('NestPay config [username] and [password] are required for API operations.');
        }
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
            throw new $exception('orderId is required for NestPay.');
        }

        return $fallback;
    }

    private function notifyUrl(): ?string
    {
        $url = trim((string) ($this->config['notify_url'] ?? ''));

        return $url !== '' ? $url : null;
    }

    private function hostedStoreType(): string
    {
        return in_array($this->storeType, self::HOSTING_STORE_TYPES, true) ? $this->storeType : '3d_pay_hosting';
    }

    private function threeDStoreType(): string
    {
        return $this->storeType === '3d_pay' ? '3d_pay' : '3d';
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
    }

    private function apiMode(): string
    {
        return !empty($this->config['test_mode']) ? 'T' : 'P';
    }

    private function clientIp(?string $clientIp): string
    {
        $ip = trim((string) ($clientIp ?? $this->config['client_ip'] ?? ''));

        return $ip !== '' ? $ip : '127.0.0.1';
    }

    private function expires(Card $card): string
    {
        $month = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
        $year = preg_replace('/\D+/', '', $card->expireYear) ?? '';
        $year = strlen($year) === 2 ? '20' . $year : $year;

        return $month . '/' . $year;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('NestPay endpoints must use HTTPS.');
        }
    }
}
