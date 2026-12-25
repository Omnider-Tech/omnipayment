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
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\NestPay\Requests\ApiRequest as NestPayApiRequest;
use OmniPayment\Gateways\NestPay\Requests\CallbackRequest as NestPayCallbackRequest;
use OmniPayment\Gateways\NestPay\Requests\PaymentFormRequest as NestPayPaymentFormRequest;
use OmniPayment\Gateways\NestPay\Responses\ApiResponse as NestPayApiResponse;
use OmniPayment\Gateways\NestPay\Responses\CallbackResponse as NestPayCallbackResponse;
use OmniPayment\Gateways\NestPay\Responses\PaymentFormResponse as NestPayPaymentFormResponse;
use OmniPayment\Gateways\NestPay\Responses\QueryResponse as NestPayQueryResponse;
use OmniPayment\Gateways\NestPay\Support\NestPayXml;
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
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\NestPayHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class NestPayGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsPreAuth, SupportsCapture
{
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

        if ($this->storeType !== '3d_pay_hosting') {
            throw new GatewayException('NestPay store_type must be 3d_pay_hosting.');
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
        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->customer?->email, $request->installment, 'Auth');

        return $this->pendingForm($form, $request->installment, 'NestPay 3D Pay Hosting form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->customer?->email, $request->installment, 'PreAuth');
        $pending = $this->pendingForm($form, $request->installment, 'NestPay PreAuth form is ready; authorization completes after callback verification.');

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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $tranType = 'Auth'): PaymentFormResponse
    {
        $fields = NestPayPaymentFormRequest::fields(
            $request,
            $this->clientId,
            $this->storeKey,
            $this->storeType,
            $this->lang,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $tranType,
            $this->notifyUrl(),
            $this->hash,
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

        if (!NestPayXml::isReadable($raw)) {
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

    private function hostedForm(
        int $amount,
        string $currency,
        ?string $orderId,
        ?string $email,
        int $installment,
        string $tranType,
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

        return $this->createPaymentForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $currency,
            customerEmail: $email,
        ), $installment, $tranType);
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
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
            installment: max(1, $installment),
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

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('NestPay endpoints must use HTTPS.');
        }
    }
}
