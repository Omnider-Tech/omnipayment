<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico;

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
use OmniPayment\Gateways\Iyzico\Requests\ApiRequest as IyzicoApiRequest;
use OmniPayment\Gateways\Iyzico\Requests\CallbackRequest as IyzicoCallbackRequest;
use OmniPayment\Gateways\Iyzico\Requests\PaymentFormRequest as IyzicoPaymentFormRequest;
use OmniPayment\Gateways\Iyzico\Responses\ApiResponse as IyzicoApiResponse;
use OmniPayment\Gateways\Iyzico\Responses\CallbackResponse as IyzicoCallbackResponse;
use OmniPayment\Gateways\Iyzico\Responses\PaymentFormResponse as IyzicoPaymentFormResponse;
use OmniPayment\Gateways\Iyzico\Responses\QueryResponse as IyzicoQueryResponse;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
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
use OmniPayment\Support\Hash\IyzicoHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class IyzicoGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsPreAuth, SupportsCapture
{
    private const PATH_INIT_AUTH = '/payment/iyzipos/checkoutform/initialize/auth/ecom';

    private const PATH_INIT_PREAUTH = '/payment/iyzipos/checkoutform/initialize/preauth/ecom';

    private const PATH_RETRIEVE = '/payment/iyzipos/checkoutform/auth/ecom/detail';

    private const PATH_DETAIL = '/payment/detail';

    private const PATH_CANCEL = '/payment/cancel';

    private const PATH_REFUND = '/v2/payment/refund';

    private const PATH_POSTAUTH = '/payment/postauth';

    private HttpClient $http;

    private IyzicoHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $apiKey;

    private string $secretKey;

    private string $locale;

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
        $this->apiKey = $this->required('api_key', 'apiKey');
        $this->secretKey = $this->required('secret_key', 'secretKey');
        $this->locale = strtolower(trim((string) ($this->config['locale'] ?? $this->config['lang'] ?? 'tr'))) ?: 'tr';
        if (!in_array($this->locale, ['tr', 'en'], true)) {
            throw new GatewayException('iyzico locale must be tr or en.');
        }
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? $this->config['clientIp'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $this->testMode = !empty($this->config['test_mode']);

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = $this->testMode ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new IyzicoHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'iyzico';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'auth',
            $request->clientIp,
            $request->customer?->email,
        );

        return $this->pendingForm($form, $request->installment, 'iyzico Checkout Form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'preauth',
            $request->clientIp,
            $request->customer?->email,
        );
        $pending = $this->pendingForm($form, $request->installment, 'iyzico PreAuth Checkout Form is ready; authorization completes after callback verification.');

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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'auth'): PaymentFormResponse
    {
        $payload = IyzicoPaymentFormRequest::payload(
            $request,
            $this->config,
            $this->locale,
            $this->clientIp,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
        );

        $path = $txnType === 'preauth' ? self::PATH_INIT_PREAUTH : self::PATH_INIT_AUTH;
        $raw = $this->post($path, $payload, PaymentException::class);

        return IyzicoPaymentFormResponse::fromRaw(
            $raw,
            trim($request->order->id),
            $request->amount,
            $this->secretKey,
            $this->hash,
            $this->formBuilder,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));

            return IyzicoCallbackResponse::fromQuery($query, $orderId, $request->amount);
        }

        $callback = IyzicoCallbackRequest::fromVerifyRequest($request);
        $token = $callback->assertToken();
        $raw = $this->post(self::PATH_RETRIEVE, IyzicoApiRequest::retrieveCheckout(
            $this->locale,
            $orderId,
            $token,
        ), VerificationException::class);

        IyzicoCallbackResponse::assertRetrieveSignature($raw, $this->secretKey, $this->hash);
        $query = IyzicoQueryResponse::fromRaw($raw, $orderId);

        return IyzicoCallbackResponse::fromRetrieve($callback, $raw, $orderId, $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = trim((string) ($request->orderId ?? ''));
        $paymentId = trim($request->transactionId);
        if ($orderId === '' && $paymentId === '') {
            throw new QueryException('orderId or transactionId is required for iyzico.');
        }

        $raw = $this->post(self::PATH_DETAIL, IyzicoApiRequest::retrievePayment(
            $this->locale,
            $orderId !== '' ? $orderId : $paymentId,
            $paymentId !== '' ? $paymentId : null,
            $orderId !== '' ? $orderId : null,
        ), QueryException::class);

        $response = IyzicoQueryResponse::fromRaw($raw, $orderId !== '' ? $orderId : $paymentId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = IyzicoQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('iyzico query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'iyzico query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $raw = $this->post(self::PATH_CANCEL, IyzicoApiRequest::cancel(
            $this->locale,
            $paymentId,
            $paymentId,
            $request->clientIp ?? $this->clientIp,
        ), CancelException::class);

        $response = IyzicoApiResponse::cancel($raw, $paymentId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'iyzico cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->orderId, RefundException::class);
        $amount = $request->amount;
        if ($amount === null) {
            $sale = $this->lookupSale($paymentId, RefundException::class);
            $amount = $sale['amount'];
        }
        if ($amount <= 0) {
            throw new RefundException('iyzico refund amount must be greater than 0.');
        }

        $raw = $this->post(self::PATH_REFUND, IyzicoApiRequest::refund(
            $this->locale,
            $paymentId,
            $paymentId,
            $amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), RefundException::class);

        $response = IyzicoApiResponse::refund($raw, $paymentId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        if ($request->amount <= 0) {
            throw new RefundException('iyzico refund amount must be greater than 0.');
        }

        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->orderId, RefundException::class);
        $raw = $this->post(self::PATH_REFUND, IyzicoApiRequest::refund(
            $this->locale,
            $paymentId,
            $paymentId,
            $request->amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), RefundException::class);

        $response = IyzicoApiResponse::partialRefund($raw, $paymentId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $amount = $request->amount;
        if ($amount <= 0) {
            $sale = $this->lookupSale($paymentId, CaptureException::class);
            $amount = $sale['amount'];
        }

        $raw = $this->post(self::PATH_POSTAUTH, IyzicoApiRequest::capture(
            $this->locale,
            $paymentId,
            $paymentId,
            $amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), CaptureException::class);

        $response = IyzicoApiResponse::capture($raw, $paymentId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'iyzico capture failed.', $raw);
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
        $successUrl = trim((string) ($this->config['success_url'] ?? $this->config['callback_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? $successUrl));
        if ($successUrl === '') {
            throw new PaymentException('iyzico pay() requires config success_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for iyzico pay().');
        }

        return $this->createPaymentForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl !== '' ? $errorUrl : $successUrl,
            currency: $currency,
            clientIp: $clientIp,
            customerEmail: $customerEmail,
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
                'token' => $form->fields['token'] ?? null,
            ],
            installment: max(1, $installment),
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, paymentId: string}
     */
    private function lookupSale(string $paymentId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(transactionId: $paymentId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = IyzicoQueryResponse::amount($query);
        if ($amount === null || $amount <= 0) {
            throw new $exception('iyzico sale amount could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'paymentId' => $paymentId,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, string $exception): array
    {
        $base = rtrim((string) ($this->endpoints['api'] ?? ''), '/');
        $url = $base . $path;
        $this->assertHttps($url);

        $body = IyzicoJson::encode($payload);
        $randomKey = $this->hash->randomKey();
        $authorization = $this->hash->authorization(
            $this->apiKey,
            $this->secretKey,
            $this->hash->uriPath($url),
            $body,
            $randomKey,
        );

        try {
            $rawBody = $this->http->post($url, $body, [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => $authorization,
                'x-iyzi-rnd' => $randomKey,
            ]);
        } catch (GatewayException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico HTTP request failed.', $e->context(), previous: $e);
        }

        $decoded = IyzicoJson::decode($rawBody);
        if ($decoded === null) {
            throw new $exception('iyzico response is unreadable; the result is uncertain.', ['_body' => $rawBody]);
        }

        return $decoded;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function paymentId(string $reference, string $exception): string
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw new $exception('paymentId is required for iyzico.');
        }

        if (preg_match('/^\d+$/', $reference) === 1) {
            return $reference;
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $reference));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico sale could not be queried.', $e->context(), previous: $e);
        }

        $paymentId = IyzicoQueryResponse::transactionId($query);
        if ($paymentId === null) {
            throw new $exception('iyzico paymentId could not be read.', $query->raw);
        }

        return $paymentId;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $apiBase = trim((string) ($this->config['api_base_url'] ?? $this->config['base_url'] ?? ''));
        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
        }

        $this->assertHttps((string) ($endpoints['api'] ?? ''));

        return $endpoints;
    }

    private function required(string $snake, string $camel): string
    {
        $value = trim((string) ($this->config[$snake] ?? $this->config[$camel] ?? ''));
        if ($value === '') {
            throw new GatewayException("iyzico config [{$snake}] is required.");
        }

        return $value;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('iyzico endpoints must use HTTPS.');
        }
    }
}
