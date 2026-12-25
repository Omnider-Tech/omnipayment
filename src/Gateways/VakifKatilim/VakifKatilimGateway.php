<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\Requests\ApiRequest as VakifKatilimApiRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\CallbackRequest as VakifKatilimCallbackRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\PaymentFormRequest as VakifKatilimPaymentFormRequest;
use OmniPayment\Gateways\VakifKatilim\Responses\ApiResponse as VakifKatilimApiResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\CallbackResponse as VakifKatilimCallbackResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\PaymentFormResponse as VakifKatilimPaymentFormResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\QueryResponse as VakifKatilimQueryResponse;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\VakifKatilimHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class VakifKatilimGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsCapture
{
    private HttpClient $http;

    private VakifKatilimHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $customerId;

    private string $userName;

    private string $password;

    private string $subMerchantId;

    private string $clientIp;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantId = $this->required('merchant_id', 'merchantId');
        $this->customerId = $this->required('customer_id', 'customerId');
        $this->userName = $this->required('username', 'user_name', 'userName');
        $this->password = $this->required('password');
        $this->subMerchantId = trim((string) ($this->config['sub_merchant_id'] ?? $this->config['subMerchantId'] ?? '0')) ?: '0';
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? '127.0.0.1')) ?: '127.0.0.1';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new VakifKatilimHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'vakif_katilim';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Vakıf Katılım pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) ($request->order?->id ?? ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Vakıf Katılım pay().');
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Vakıf Katılım ortak ödeme form is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->action,
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
            installment: max(1, $request->installment),
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $fields = VakifKatilimPaymentFormRequest::fields(
            $request,
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $this->hash,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return VakifKatilimPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['MerchantOrderId'],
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

            return VakifKatilimCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = VakifKatilimCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified($this->password, trim($request->orderId), $this->hash);

        if (!$callback->isApproved()) {
            return VakifKatilimCallbackResponse::failed($callback, trim($request->orderId));
        }

        if ($callback->needsProvision()) {
            $okUrl = trim((string) ($this->config['success_url'] ?? $callback->raw['OkUrl'] ?? ''));
            $failUrl = trim((string) ($this->config['error_url'] ?? $callback->raw['FailUrl'] ?? ''));
            if ($okUrl === '' || $failUrl === '') {
                throw new VerificationException('Vakıf Katılım provision requires success_url and error_url.', $callback->raw);
            }

            $raw = $this->postApi('ThreeDModelProvisionGate', VakifKatilimApiRequest::provision(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                trim($request->orderId),
                $request->amount,
                1,
                $okUrl,
                $failUrl,
                (string) $callback->md,
                $this->password,
                $this->hash,
            ));
            $provision = VakifKatilimApiResponse::payment($raw, trim($request->orderId));
            if (!$provision->success) {
                throw new VerificationException($provision->resultDetail ?: 'Vakıf Katılım provision failed.', $raw);
            }
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Vakıf Katılım query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return VakifKatilimCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postApi('SelectOrderByMerchantOrderId', VakifKatilimApiRequest::query(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $this->password,
            $this->hash,
        ));

        if (VakifKatilimXml::responseCode($raw) === null && VakifKatilimXml::orderContract($raw) === []) {
            throw new QueryException('Vakıf Katılım query response is unreadable; the result is uncertain.', $raw);
        }

        $response = VakifKatilimQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = VakifKatilimQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('Vakıf Katılım query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Vakıf Katılım query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $sale = $this->lookupSale($orderId, CancelException::class);
        $raw = $this->postApi('SaleReversal', VakifKatilimApiRequest::cancel(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $sale['remoteOrderId'],
            $sale['amount'],
            $this->password,
            $this->hash,
        ));
        $response = VakifKatilimApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Vakıf Katılım cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $sale = $this->lookupSale($orderId, RefundException::class);
        $amount = $request->amount ?? $sale['amount'];
        if ($amount <= 0) {
            throw new RefundException('Vakıf Katılım refund amount must be greater than 0.');
        }
        if ($amount !== $sale['amount']) {
            throw new RefundException('Vakıf Katılım full refund amount must match the remaining sale amount.');
        }

        $raw = $this->postApi('DrawBack', VakifKatilimApiRequest::refund(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $sale['remoteOrderId'],
            $amount,
            $this->password,
            $this->hash,
        ));
        $response = VakifKatilimApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıf Katılım refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('Vakıf Katılım refund amount must be greater than 0.');
        }
        $sale = $this->lookupSale($orderId, RefundException::class);
        if ($request->amount >= $sale['amount']) {
            throw new RefundException('Vakıf Katılım partial refund amount must be less than the remaining sale amount.');
        }

        $raw = $this->postApi('PartialDrawBack', VakifKatilimApiRequest::refund(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $sale['remoteOrderId'],
            $request->amount,
            $this->password,
            $this->hash,
        ));
        $response = VakifKatilimApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıf Katılım partial refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $sale = $this->lookupSale($orderId, CaptureException::class);
        $raw = $this->postApi('PreAuthorizatenClose', VakifKatilimApiRequest::capture(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $sale['remoteOrderId'],
            $request->clientIp ?? $this->clientIp,
            $this->password,
            $this->hash,
        ));
        $response = VakifKatilimApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Vakıf Katılım capture failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postApi(string $path, array $payload): array
    {
        $rawXml = $this->http->post(
            rtrim((string) ($this->endpoints['api'] ?? ''), '/') . '/' . $path,
            VakifKatilimXml::encode($payload),
            [
                'Content-Type' => 'text/xml; charset=utf-8',
                'Accept' => 'application/xml, text/xml, */*',
            ],
        );
        $decoded = VakifKatilimXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, remoteOrderId: string}
     */
    private function lookupSale(string $orderId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(orderId: $orderId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'Vakıf Katılım sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = VakifKatilimQueryResponse::amount($query);
        $remoteOrderId = VakifKatilimQueryResponse::remoteOrderId($query);
        if ($amount === null || $amount <= 0 || $remoteOrderId === null) {
            throw new $exception('Vakıf Katılım sale identifiers could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'remoteOrderId' => $remoteOrderId,
        ];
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

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('Vakıf Katılım config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for Vakıf Katılım.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Vakıf Katılım endpoints must use HTTPS.');
        }
    }
}
