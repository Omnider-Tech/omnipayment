<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFor;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\PayFor\Requests\ApiRequest as PayForApiRequest;
use OmniPayment\Gateways\PayFor\Requests\CallbackRequest as PayForCallbackRequest;
use OmniPayment\Gateways\PayFor\Requests\PaymentFormRequest as PayForPaymentFormRequest;
use OmniPayment\Gateways\PayFor\Responses\ApiResponse as PayForApiResponse;
use OmniPayment\Gateways\PayFor\Responses\CallbackResponse as PayForCallbackResponse;
use OmniPayment\Gateways\PayFor\Responses\PaymentFormResponse as PayForPaymentFormResponse;
use OmniPayment\Gateways\PayFor\Responses\QueryResponse as PayForQueryResponse;
use OmniPayment\Gateways\PayFor\Support\PayForXml;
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
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\PayForHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class PayForGateway implements PaymentGatewayInterface, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture
{
    /** @var list<string> */
    private const SECURE_TYPES = ['3DHost', '3DModel', '3DPay'];

    private HttpClient $http;

    private PayForHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $userCode;

    private string $userPass;

    private string $merchantPass;

    private string $mbrId;

    private string $lang;

    private string $secureType;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        protected readonly array $config,
        array $options = [],
        private readonly string $bank = 'qnb',
        private readonly string $gatewayName = 'payfor',
    ) {
        $this->merchantId = $this->required('merchant_id', 'merchantId');
        $this->userCode = $this->required('user_code', 'userCode');
        $this->merchantPass = $this->required('merchant_pass', 'merchantPass');
        $this->userPass = trim((string) ($this->config['user_pass'] ?? $this->config['userPass'] ?? ''));
        $this->lang = strtoupper(trim((string) ($this->config['lang'] ?? 'TR'))) ?: 'TR';
        $this->secureType = $this->normalizeSecureType(
            (string) ($this->config['secure_type'] ?? $this->config['store_type'] ?? '3DHost'),
        );

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $bankCatalog = $catalog['banks'][$this->bank] ?? [];
        $this->mbrId = trim((string) ($this->config['mbr_id'] ?? $this->config['mbrId'] ?? $bankCatalog['mbr_id'] ?? '5')) ?: '5';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($bankCatalog, $mode);
        $this->hash = new PayForHash();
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
                return $this->apiSale('Auth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment);
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->installment,
                'Auth',
                $request->card,
                $this->threeDSecureType(),
            );

            return $this->pendingForm($form, $request->installment, 'PayFor 3D form is ready; collection completes after callback verification.');
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth');

        return $this->pendingForm($form, $request->installment, 'PayFor 3DHost form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($request->order?->id, $request->amount, $request->installment));
        }

        if ($request->card !== null) {
            if ($this->allowsNonSecure()) {
                return $this->asPreAuth($this->apiSale('PreAuth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment));
            }

            $form = $this->cardForm(
                $request->amount,
                $request->currency,
                $request->order?->id,
                $request->installment,
                'PreAuth',
                $request->card,
                $this->threeDSecureType(),
            );
            $pending = $this->pendingForm($form, $request->installment, 'PayFor 3D PreAuth form is ready; authorization completes after callback verification.');

            return $this->asPreAuth($pending);
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'PreAuth');
        $pending = $this->pendingForm($form, $request->installment, 'PayFor PreAuth form is ready; authorization completes after callback verification.');

        return $this->asPreAuth($pending);
    }

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'Auth'): PaymentFormResponse
    {
        return $this->buildForm(
            $request,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
            '3DHost',
            null,
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayFor 3D form.');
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
                'fields' => PayForXml::sanitize($form->fields),
                'orderId' => $orderId,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $orderId = trim($request->verifyEnrollmentRequestId);
        if ($orderId === '') {
            throw new VerificationException('verifyEnrollmentRequestId is required for PayFor 3D verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for PayFor 3D verification.');
        }

        PayForPaymentFormRequest::assertCurrency($request->currency);

        $callback = PayForCallbackRequest::fromVerifyRequest(new PaymentFormVerifyRequest(
            payload: $request->payload,
            orderId: $orderId,
            amount: $request->amount,
            currency: $request->currency,
        ));
        $callback->assertVerified(
            $this->merchantPass,
            $this->merchantId,
            $this->userCode,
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

            return PayForCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = PayForCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified(
            $this->merchantPass,
            $this->merchantId,
            $this->userCode,
            trim($request->orderId),
            $request->amount,
            $this->hash,
        );

        if ($callback->isClassicThreeD() || ($this->secureType === '3DModel' && $callback->requestGuid !== null && !$callback->isApproved())) {
            return $this->provisionHostCallback($callback, $request);
        }

        if (!$callback->isApproved()) {
            return PayForCallbackResponse::failed($callback, trim($request->orderId));
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'PayFor query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return PayForCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postApi(PayForApiRequest::query(), $orderId);

        if (!PayForXml::isReadable($raw)) {
            throw new QueryException('PayFor query response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = PayForQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('PayFor query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'PayFor query failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for PayFor queryDetailed.');
        }

        $raw = $this->postApi(PayForApiRequest::history($orderId));
        if (!PayForXml::isHistoryReadable($raw)) {
            throw new QueryException('PayFor order history response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForQueryResponse::fromHistory($raw, $orderId);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'PayFor order history failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $currency = PayForPaymentFormRequest::requireCurrency($currency)->value;
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $raw = $this->postApi(PayForApiRequest::cancel($currency), $orderId);

        if (!PayForXml::isReadable($raw)) {
            throw new CancelException('PayFor cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'PayFor cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        PayForPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);
        if ($amount <= 0) {
            throw new RefundException('PayFor refund amount must be greater than 0.');
        }

        $raw = $this->postApi(PayForApiRequest::refund($amount, $request->currency), $orderId);
        if (!PayForXml::isReadable($raw)) {
            throw new RefundException('PayFor refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayFor refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        PayForPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('PayFor refund amount must be greater than 0.');
        }

        $raw = $this->postApi(PayForApiRequest::refund($request->amount, $request->currency), $orderId);
        if (!PayForXml::isReadable($raw)) {
            throw new RefundException('PayFor refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayFor partial refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        PayForPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        if ($request->amount < 0) {
            throw new CaptureException('PayFor capture amount must be greater than 0.');
        }
        $amount = $request->amount > 0 ? $request->amount : $this->queryAmount($orderId);
        $raw = $this->postApi(PayForApiRequest::capture($amount, $request->currency), $orderId);

        if (!PayForXml::isReadable($raw)) {
            throw new CaptureException('PayFor capture response is unreadable; the result is uncertain.', $raw);
        }

        $response = PayForApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'PayFor capture failed.', $raw);
        }

        return $response;
    }

    private function hostedForm(
        int $amount,
        string $currency,
        ?string $orderId,
        int $installment,
        string $txnType,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('PayFor pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayFor pay().');
        }

        return $this->createPaymentForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
        ), $installment, $txnType);
    }

    private function cardForm(
        int $amount,
        string $currency,
        ?string $orderId,
        int $installment,
        string $txnType,
        Card $card,
        string $secureType,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('PayFor pay() requires config success_url and error_url; otherwise use createThreeDForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PayFor pay().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
        ), $installment, $txnType, $secureType, $card);
    }

    private function buildForm(
        PaymentFormRequest $request,
        int $installment,
        string $txnType,
        string $secureType,
        ?Card $card,
    ): PaymentFormResponse {
        $fields = PayForPaymentFormRequest::fields(
            $request,
            $this->mbrId,
            $this->merchantId,
            $this->userCode,
            $this->merchantPass,
            $this->lang,
            $installment,
            $txnType,
            $this->hash,
            $secureType,
            $card,
        );

        $action = $secureType === '3DHost'
            ? (string) ($this->endpoints['payment'] ?? '')
            : (string) ($this->endpoints['gateway_3d'] ?? '');
        $this->assertHttps($action);

        return PayForPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['OrderId'],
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
                'fields' => PayForXml::sanitize($form->fields),
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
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
    ): PaymentResponse {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for PayFor pay().');
        }

        PayForPaymentFormRequest::assertCurrency($currency);
        $raw = $this->postApi(PayForApiRequest::sale($type, $resolved, $amount, $currency, $installment, $card));
        if (!PayForXml::isReadable($raw)) {
            throw new PaymentException('PayFor payment response is unreadable; the result is uncertain.', PayForXml::sanitize($raw));
        }

        $response = PayForApiResponse::payment($raw, $resolved, $installment, $type === 'PreAuth');
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFor payment failed.', $response->raw);
        }

        return $response;
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for PayFor pay().');
        }

        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'PayFor payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: PayForQueryResponse::transactionId($query),
            orderId: $resolved,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function verifyPayModel(PayForCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isApproved()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: null,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: PayForXml::sanitize($callback->raw),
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
                $e->getMessage() ?: 'PayFor query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        $authorized = $query->status === 'authorized' || $callback->isPreAuth();
        $success = $query->success || $authorized;

        return new VerifyResponse(
            success: $success,
            status: $query->pending ? 'pending' : ($authorized && !$query->success ? 'authorized' : ($success ? 'paid' : 'failed')),
            mdStatus: $callback->threeDStatus,
            eci: null,
            cavv: null,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => PayForXml::sanitize($callback->raw),
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function verifyClassic(PayForCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isThreeDAuthenticated()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: null,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: PayForXml::sanitize($callback->raw),
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        $provision = $this->provision($callback, $orderId);
        if (!$provision->success) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: null,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: [
                    'callback' => PayForXml::sanitize($callback->raw),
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
                $e->getMessage() ?: 'PayFor query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return new VerifyResponse(
            success: true,
            status: $provision->status === TransactionStatus::Authorized ? 'authorized' : 'paid',
            mdStatus: $callback->threeDStatus,
            eci: null,
            cavv: null,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => PayForXml::sanitize($callback->raw),
                'provision' => $provision->raw,
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function provisionHostCallback(PayForCallbackRequest $callback, PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if (!$callback->isThreeDAuthenticated()) {
            return PayForCallbackResponse::failed($callback, $orderId);
        }

        $provision = $this->provision($callback, $orderId);
        if (!$provision->success) {
            return PayForCallbackResponse::failed($callback, $orderId);
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'PayFor query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return PayForCallbackResponse::fromCallback($callback, $orderId, $request->amount, $query);
    }

    private function provision(PayForCallbackRequest $callback, string $orderId): PaymentResponse
    {
        $requestGuid = trim((string) $callback->requestGuid);
        if ($requestGuid === '') {
            throw new VerificationException('PayFor classic 3D callback is missing RequestGuid.', PayForXml::sanitize($callback->raw));
        }

        $raw = $this->postApi(PayForApiRequest::provision($requestGuid, $orderId));
        if (!PayForXml::isReadable($raw)) {
            throw new VerificationException('PayFor 3D provision response is unreadable; the result is uncertain.', PayForXml::sanitize($raw));
        }

        return PayForApiResponse::payment($raw, $orderId, $callback->installment, $callback->isPreAuth());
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
        $amount = PayForQueryResponse::amount($query);
        if ($amount === null || $amount <= 0) {
            throw new RefundException('PayFor sale amount could not be read for refund.', $query->raw);
        }

        return $amount;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function postApi(array $body, ?string $orgOrderId = null): array
    {
        $this->assertApiCredentials();
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $xml = PayForXml::encode(PayForApiRequest::payload(
            $this->mbrId,
            $this->merchantId,
            $this->userCode,
            $this->userPass,
            $this->lang,
            $body,
            $orgOrderId,
        ));

        $rawXml = $this->http->post($url, $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'application/xml, text/xml, application/json, */*',
        ]);

        $decoded = PayForXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $bankCatalog
     * @return array<string, string>
     */
    private function resolveEndpoints(array $bankCatalog, string $mode): array
    {
        $endpoints = $bankCatalog[$mode] ?? [];

        $paymentUrl = trim((string) ($this->config['payment_url'] ?? $this->config['endpoint'] ?? ''));
        $gateway3d = trim((string) ($this->config['gateway_3d_url'] ?? $this->config['payment_3d_url'] ?? ''));
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));

        if ($paymentUrl !== '') {
            if (preg_match('#/Default\.aspx$#i', $paymentUrl) === 1) {
                $endpoints['gateway_3d'] = $paymentUrl;
                $endpoints['payment'] = (string) preg_replace('#/Default\.aspx$#i', '/3DHost.aspx', $paymentUrl);
            } else {
                $endpoints['payment'] = $paymentUrl;
                if ($gateway3d === '') {
                    $endpoints['gateway_3d'] = (string) preg_replace('#/3DHost\.aspx$#i', '/Default.aspx', $paymentUrl);
                }
            }
            if ($apiBase === '') {
                $endpoints['api'] = (string) preg_replace('#/(3DHost|Default)\.aspx$#i', '/XMLGate.aspx', $paymentUrl);
            }
        }

        if ($gateway3d !== '') {
            $endpoints['gateway_3d'] = $gateway3d;
        }

        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
        }

        foreach (['payment', 'gateway_3d', 'api'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function normalizeSecureType(string $value): string
    {
        $normalized = strtolower(trim($value));
        $mapped = match ($normalized) {
            '', '3dhost', '3d_host', '3d_pay_hosting', 'pay_hosting' => '3DHost',
            '3dpay', '3d_pay' => '3DPay',
            '3dmodel', '3d_model', '3d', '3d_secure' => '3DModel',
            default => $value,
        };

        if (!in_array($mapped, self::SECURE_TYPES, true)) {
            throw new GatewayException('PayFor secure_type must be 3DHost, 3DModel or 3DPay.');
        }

        return $mapped;
    }

    private function threeDSecureType(): string
    {
        return $this->secureType === '3DPay' ? '3DPay' : '3DModel';
    }

    private function isPayModelCallback(PayForCallbackRequest $callback): bool
    {
        $secureType = strtolower((string) $callback->secureType);
        if (in_array($secureType, ['3dpay', '3dhost'], true)) {
            return true;
        }
        if ($secureType === '3dmodel') {
            return false;
        }

        return $this->threeDSecureType() === '3DPay' && !$callback->isClassicThreeD();
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
    }

    private function required(string $snake, string $camel): string
    {
        $value = trim((string) ($this->config[$snake] ?? $this->config[$camel] ?? ''));
        if ($value === '') {
            throw new GatewayException("PayFor config [{$snake}] is required.");
        }

        return $value;
    }

    private function assertApiCredentials(): void
    {
        if ($this->userPass === '') {
            throw new GatewayException('PayFor config [user_pass] is required for API operations.');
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
            throw new $exception('orderId is required for PayFor.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('PayFor endpoints must use HTTPS.');
        }
    }
}
