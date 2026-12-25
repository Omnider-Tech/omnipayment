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
use OmniPayment\Contracts\SupportsRefund;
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
use OmniPayment\Support\Hash\PayForHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class PayForGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsPreAuth, SupportsCapture
{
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
        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth');

        return $this->pendingForm($form, $request->installment, 'PayFor 3DHost form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $form = $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'PreAuth');
        $pending = $this->pendingForm($form, $request->installment, 'PayFor PreAuth form is ready; authorization completes after callback verification.');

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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'Auth'): PaymentFormResponse
    {
        $fields = PayForPaymentFormRequest::fields(
            $request,
            $this->mbrId,
            $this->merchantId,
            $this->userCode,
            $this->merchantPass,
            $this->lang,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
            $this->hash,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return PayForPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['OrderId'],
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
    private function postApi(array $body, string $orderId): array
    {
        $this->assertApiCredentials();
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $xml = PayForXml::encode(PayForApiRequest::payload(
            $this->mbrId,
            $this->merchantId,
            $this->userCode,
            $this->userPass,
            $orderId,
            $this->lang,
            $body,
        ));

        $rawXml = $this->http->post($url, $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'application/xml, text/xml, */*',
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
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));

        if ($paymentUrl !== '') {
            $endpoints['payment'] = $paymentUrl;
            if ($apiBase === '') {
                $endpoints['api'] = (string) preg_replace('#/3DHost\.aspx$#i', '/XMLGate.aspx', $paymentUrl);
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
