<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Garanti;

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
use OmniPayment\Gateways\Garanti\Requests\ApiRequest as GarantiApiRequest;
use OmniPayment\Gateways\Garanti\Requests\CallbackRequest as GarantiCallbackRequest;
use OmniPayment\Gateways\Garanti\Requests\PaymentFormRequest as GarantiPaymentFormRequest;
use OmniPayment\Gateways\Garanti\Responses\ApiResponse as GarantiApiResponse;
use OmniPayment\Gateways\Garanti\Responses\CallbackResponse as GarantiCallbackResponse;
use OmniPayment\Gateways\Garanti\Responses\PaymentFormResponse as GarantiPaymentFormResponse;
use OmniPayment\Gateways\Garanti\Responses\QueryResponse as GarantiQueryResponse;
use OmniPayment\Gateways\Garanti\Support\GarantiXml;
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
use OmniPayment\Support\Hash\GarantiHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class GarantiGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsPreAuth, SupportsCapture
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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'sales'): PaymentFormResponse
    {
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
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
            $this->testMode,
            $this->secure3d,
            $this->hash,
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
     * @return array<string, mixed>
     */
    private function postApi(
        array $transaction,
        string $orderId,
        string $provUser,
        string $password,
        string $clientIp,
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
}
