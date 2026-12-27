<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Denizbank;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Denizbank\Requests\ApiRequest as DenizbankApiRequest;
use OmniPayment\Gateways\Denizbank\Requests\CallbackRequest as DenizbankCallbackRequest;
use OmniPayment\Gateways\Denizbank\Requests\PaymentFormRequest as DenizbankPaymentFormRequest;
use OmniPayment\Gateways\Denizbank\Responses\ApiResponse as DenizbankApiResponse;
use OmniPayment\Gateways\Denizbank\Responses\CallbackResponse as DenizbankCallbackResponse;
use OmniPayment\Gateways\Denizbank\Responses\PaymentFormResponse as DenizbankPaymentFormResponse;
use OmniPayment\Gateways\Denizbank\Responses\QueryResponse as DenizbankQueryResponse;
use OmniPayment\Gateways\Denizbank\Support\InterPosResponse;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\InterPosHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class DenizbankGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture
{
    /** @var list<string> */
    private const SECURE_TYPES = ['3DHost', '3DModel', '3DPay'];

    private HttpClient $http;

    private InterPosHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $shopCode;

    private string $userCode;

    private string $userPass;

    private string $merchantPass;

    private string $lang;

    private string $secureType;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->shopCode = $this->required(['merchant_id', 'merchantId', 'shop_code', 'shopCode']);
        $this->userCode = $this->required(['user_code', 'userCode', 'username']);
        $this->merchantPass = $this->required(['merchant_pass', 'merchantPass', 'store_key', 'storeKey']);
        $this->userPass = trim((string) ($this->config['user_pass'] ?? $this->config['userPass'] ?? $this->config['password'] ?? ''));
        $this->lang = strtolower(trim((string) ($this->config['lang'] ?? 'tr'))) ?: 'tr';
        $this->secureType = $this->normalizeSecureType(
            (string) ($this->config['secure_type'] ?? $this->config['store_type'] ?? '3DHost'),
        );

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? [], $mode);
        $this->hash = new InterPosHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'denizbank';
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

            return $this->pendingForm($form, $request->installment, 'DenizBank 3D form is ready; collection completes after callback verification.');
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth');

        return $this->pendingForm($form, $request->installment, 'DenizBank 3DHost form is ready; collection completes after callback verification.');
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
            $pending = $this->pendingForm($form, $request->installment, 'DenizBank 3D PreAuth form is ready; authorization completes after callback verification.');

            return $this->asPreAuth($pending);
        }

        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'PreAuth');
        $pending = $this->pendingForm($form, $request->installment, 'DenizBank PreAuth form is ready; authorization completes after callback verification.');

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
            throw new PaymentException('order.id is required for DenizBank 3D form.');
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
                'fields' => InterPosResponse::sanitize($form->fields),
                'orderId' => $orderId,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $orderId = trim($request->verifyEnrollmentRequestId);
        if ($orderId === '') {
            throw new VerificationException('verifyEnrollmentRequestId is required for DenizBank 3D verification.');
        }

        if ($request->amount <= 0) {
            throw new VerificationException('amount is required for DenizBank 3D verification.');
        }

        DenizbankPaymentFormRequest::assertCurrency($request->currency);

        $callback = DenizbankCallbackRequest::fromVerifyRequest(new PaymentFormVerifyRequest(
            payload: $request->payload,
            orderId: $orderId,
            amount: $request->amount,
            currency: $request->currency,
        ));
        $callback->assertVerified(
            $this->merchantPass,
            $this->shopCode,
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

            return DenizbankCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = DenizbankCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified(
            $this->merchantPass,
            $this->shopCode,
            trim($request->orderId),
            $request->amount,
            $this->hash,
        );

        if ($callback->isClassicThreeD() || ($this->secureType === '3DModel' && !$callback->isApproved())) {
            return $this->provisionHostCallback($callback, $request);
        }

        if (!$callback->isApproved()) {
            return DenizbankCallbackResponse::failed($callback, trim($request->orderId));
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'DenizBank query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return DenizbankCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postApi(DenizbankApiRequest::query($orderId, $this->lang));

        if ($raw === []) {
            throw new QueryException('DenizBank query response is unreadable; the result is uncertain.');
        }

        $response = DenizbankQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = DenizbankQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('DenizBank query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'DenizBank query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $raw = $this->postApi(DenizbankApiRequest::cancel($orderId, $this->lang));

        if ($raw === []) {
            throw new CancelException('DenizBank cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = DenizbankApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'DenizBank cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        DenizbankPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);
        if ($amount <= 0) {
            throw new RefundException('DenizBank refund amount must be greater than 0.');
        }

        $raw = $this->postApi(DenizbankApiRequest::refund($orderId, $amount, $this->lang));
        if ($raw === []) {
            throw new RefundException('DenizBank refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = DenizbankApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'DenizBank refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        DenizbankPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('DenizBank refund amount must be greater than 0.');
        }

        $raw = $this->postApi(DenizbankApiRequest::refund($orderId, $request->amount, $this->lang));
        if ($raw === []) {
            throw new RefundException('DenizBank refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = DenizbankApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'DenizBank partial refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        DenizbankPaymentFormRequest::assertCurrency($request->currency);
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        if ($request->amount < 0) {
            throw new CaptureException('DenizBank capture amount must be greater than 0.');
        }
        $amount = $request->amount > 0 ? $request->amount : $this->queryAmount($orderId);
        $raw = $this->postApi(DenizbankApiRequest::capture($orderId, $amount, $request->currency, $this->lang));

        if ($raw === []) {
            throw new CaptureException('DenizBank capture response is unreadable; the result is uncertain.', $raw);
        }

        $response = DenizbankApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'DenizBank capture failed.', $raw);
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
            throw new PaymentException('DenizBank pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for DenizBank pay().');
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
            throw new PaymentException('DenizBank pay() requires config success_url and error_url; otherwise use createThreeDForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for DenizBank pay().');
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
        $fields = DenizbankPaymentFormRequest::fields(
            $request,
            $this->shopCode,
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

        return DenizbankPaymentFormResponse::fromFields(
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
                'fields' => InterPosResponse::sanitize($form->fields),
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
            throw new PaymentException('order.id is required for DenizBank pay().');
        }

        DenizbankPaymentFormRequest::assertCurrency($currency);
        $raw = $this->postApi(DenizbankApiRequest::sale($type, $resolved, $amount, $currency, $installment, $card, $this->lang));
        if ($raw === []) {
            throw new PaymentException('DenizBank payment response is unreadable; the result is uncertain.');
        }

        $response = DenizbankApiResponse::payment($raw, $resolved, $installment, $type === 'PreAuth');
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'DenizBank payment failed.', $response->raw);
        }

        return $response;
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for DenizBank pay().');
        }

        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'DenizBank payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: DenizbankQueryResponse::transactionId($query),
            orderId: $resolved,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function verifyPayModel(DenizbankCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isApproved()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: $callback->eci,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: InterPosResponse::sanitize($callback->raw),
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
                $e->getMessage() ?: 'DenizBank query did not approve the payment.',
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
            eci: $callback->eci,
            cavv: null,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => InterPosResponse::sanitize($callback->raw),
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function verifyClassic(DenizbankCallbackRequest $callback, string $orderId, VerifyRequest $request): VerifyResponse
    {
        if (!$callback->isThreeDAuthenticated()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: $callback->eci,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: InterPosResponse::sanitize($callback->raw),
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? $callback->installment,
            );
        }

        $provision = $this->provision($callback, $orderId, $request->amount, $request->currency, $request->installment ?? $callback->installment);
        if (!$provision->success) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->threeDStatus,
                eci: $callback->eci,
                cavv: null,
                mpiTransactionId: $orderId,
                raw: [
                    'callback' => InterPosResponse::sanitize($callback->raw),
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
                $e->getMessage() ?: 'DenizBank query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return new VerifyResponse(
            success: true,
            status: $provision->status === TransactionStatus::Authorized ? 'authorized' : 'paid',
            mdStatus: $callback->threeDStatus,
            eci: $callback->eci,
            cavv: null,
            mpiTransactionId: $orderId,
            raw: [
                'callback' => InterPosResponse::sanitize($callback->raw),
                'provision' => $provision->raw,
                'query' => $query->raw,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? $callback->installment,
        );
    }

    private function provisionHostCallback(DenizbankCallbackRequest $callback, PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if (!$callback->isThreeDAuthenticated()) {
            return DenizbankCallbackResponse::failed($callback, $orderId);
        }

        $provision = $this->provision($callback, $orderId, $request->amount, $request->currency, $callback->installment);
        if (!$provision->success) {
            return DenizbankCallbackResponse::failed($callback, $orderId);
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'DenizBank query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return DenizbankCallbackResponse::fromCallback($callback, $orderId, $request->amount, $query);
    }

    private function provision(
        DenizbankCallbackRequest $callback,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
    ): PaymentResponse {
        $md = trim((string) $callback->md);
        if ($md === '') {
            throw new VerificationException('DenizBank classic 3D callback is missing MD.', InterPosResponse::sanitize($callback->raw));
        }

        $txnType = $callback->isPreAuth() ? 'PreAuth' : 'Auth';
        $raw = $this->postApi(DenizbankApiRequest::provision(
            $txnType,
            $orderId,
            $amount,
            $currency,
            $installment,
            $callback->raw,
            $this->lang,
        ));
        if ($raw === []) {
            throw new VerificationException('DenizBank 3D provision response is unreadable; the result is uncertain.');
        }

        return DenizbankApiResponse::payment($raw, $orderId, $installment, $callback->isPreAuth());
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
        $amount = DenizbankQueryResponse::amount($query);
        if ($amount === null || $amount <= 0) {
            throw new RefundException('DenizBank sale amount could not be read for refund.', $query->raw);
        }

        return $amount;
    }

    /**
     * @param array<string, string> $body
     * @return array<string, string>
     */
    private function postApi(array $body): array
    {
        $this->assertApiCredentials();
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $rawBody = $this->http->postForm($url, DenizbankApiRequest::payload(
            $this->shopCode,
            $this->userCode,
            $this->userPass,
            $body,
        ));

        $decoded = InterPosResponse::decode($rawBody);
        if ($decoded === null) {
            return [];
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    private function resolveEndpoints(array $defaults, string $mode): array
    {
        unset($mode);
        $endpoints = $defaults;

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
                $endpoints['api'] = (string) preg_replace('#/3DHost\.aspx$#i', '/Default.aspx', (string) $endpoints['gateway_3d']);
            }
        }

        if ($gateway3d !== '') {
            $endpoints['gateway_3d'] = $gateway3d;
            if ($apiBase === '') {
                $endpoints['api'] = $gateway3d;
            }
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
            throw new GatewayException('DenizBank secure_type must be 3DHost, 3DModel or 3DPay.');
        }

        return $mapped;
    }

    private function threeDSecureType(): string
    {
        return $this->secureType === '3DPay' ? '3DPay' : '3DModel';
    }

    private function isPayModelCallback(DenizbankCallbackRequest $callback): bool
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

    /**
     * @param list<string> $keys
     */
    private function required(array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('DenizBank config [' . $keys[0] . '] is required.');
    }

    private function assertApiCredentials(): void
    {
        if ($this->userPass === '') {
            throw new GatewayException('DenizBank config [user_pass] is required for API operations.');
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
            throw new $exception('orderId is required for DenizBank.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('DenizBank endpoints must use HTTPS.');
        }
    }
}
