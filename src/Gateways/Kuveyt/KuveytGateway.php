<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Kuveyt;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Kuveyt\Requests\ApiRequest as KuveytApiRequest;
use OmniPayment\Gateways\Kuveyt\Requests\CallbackRequest as KuveytCallbackRequest;
use OmniPayment\Gateways\Kuveyt\Requests\ThreeDFormRequest as KuveytThreeDFormRequest;
use OmniPayment\Gateways\Kuveyt\Responses\ApiResponse as KuveytApiResponse;
use OmniPayment\Gateways\Kuveyt\Responses\QueryResponse as KuveytQueryResponse;
use OmniPayment\Gateways\Kuveyt\Support\KuveytXml;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Hash\KuveytHash;
use OmniPayment\Support\Http\HttpClient;

final class KuveytGateway implements PaymentGatewayInterface, SupportsThreeD, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel
{
    private HttpClient $http;

    private KuveytHash $hash;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $customerId;

    private string $userName;

    private string $password;

    private string $clientIp;

    /** @var array<string, string> */
    private array $billing;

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
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $this->billing = [
            'city' => trim((string) ($this->config['bill_city'] ?? 'Istanbul')) ?: 'Istanbul',
            'country' => trim((string) ($this->config['bill_country'] ?? '792')) ?: '792',
            'address' => trim((string) ($this->config['bill_address'] ?? 'Address')) ?: 'Address',
            'postcode' => trim((string) ($this->config['bill_postcode'] ?? '34000')) ?: '34000',
            'state' => trim((string) ($this->config['bill_state'] ?? '34')) ?: '34',
            'email' => trim((string) ($this->config['email'] ?? 'merchant@example.com')) ?: 'merchant@example.com',
            'phone_cc' => trim((string) ($this->config['phone_cc'] ?? '90')) ?: '90',
            'phone' => trim((string) ($this->config['phone'] ?? '5555555555')) ?: '5555555555',
        ];

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new KuveytHash();
    }

    public function name(): string
    {
        return 'kuveyt';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Kuveyt pay().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Kuveyt amount must be greater than 0.');
        }

        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            $raw = $this->postXml('ThreeDModelProvisionGate', KuveytApiRequest::provision(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->password,
                $orderId,
                $request->amount,
                $request->currency,
                $request->installment,
                (string) $request->mpiTransactionId,
                $this->hash,
            ));
            $response = KuveytApiResponse::payment($raw, $orderId);
            if (!$response->success) {
                throw new PaymentException($response->resultDetail ?: 'Kuveyt 3D provision failed.', $raw);
            }

            return $response;
        }

        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('Kuveyt non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }

        if ($request->card === null) {
            throw new PaymentException('Kuveyt non-secure sale requires card.');
        }

        $card = $request->card;
        $raw = $this->postXml('Non3DPayGate', KuveytApiRequest::nonSecure(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            preg_replace('/\D+/', '', $card->number) ?? $card->number,
            substr($card->expiryYyMm(), 0, 2),
            substr($card->expiryYyMm(), 2, 2),
            (string) ($card->cvv ?? ''),
            (string) ($card->holderName ?? 'Card Holder'),
            $this->hash,
        ));
        $response = KuveytApiResponse::payment($raw, $orderId);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Kuveyt payment failed.', $raw);
        }

        return $response;
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $payload = KuveytThreeDFormRequest::payload(
            $request,
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $this->clientIp,
            $this->billing,
            $this->hash,
        );
        $html = $this->http->post(
            $this->endpoint('payment') . '/ThreeDModelPayGate',
            KuveytXml::encode($payload),
            [
                'Content-Type' => 'text/xml; charset=utf-8',
                'Accept' => 'text/html, application/xml, */*',
            ],
        );

        $verifyId = $request->verifyEnrollmentRequestId ?: trim((string) ($request->order !== null ? $request->order->id : ''));
        $looksHtml = stripos($html, '<html') !== false || stripos($html, '<form') !== false;

        return new ThreeDFormResponse(
            enrolled: $looksHtml,
            status: $looksHtml ? 'Y' : 'N',
            acsUrl: null,
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $verifyId,
            html: $html,
            fields: [],
            raw: ['html' => $html],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $callback = KuveytCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified($this->password, $request->amount, $this->hash);

        if (!$callback->isApproved()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->responseCode,
                eci: null,
                cavv: null,
                mpiTransactionId: $callback->md,
                raw: $callback->raw,
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? 1,
            );
        }

        if ($callback->md === null) {
            throw new VerificationException('Kuveyt callback MD is missing.', $callback->raw);
        }

        return new VerifyResponse(
            success: true,
            status: 'authenticated',
            mdStatus: $callback->responseCode,
            eci: null,
            cavv: null,
            mpiTransactionId: $callback->md,
            raw: $callback->raw + ['orderId' => $callback->orderId, 'remoteOrderId' => $callback->remoteOrderId],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postSoap('GetMerchantOrderDetail', KuveytApiRequest::soap(
            'GetMerchantOrderDetail',
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $orderId,
            $currency,
            0,
            null,
            null,
            null,
            null,
            $this->hash,
        ));

        $response = KuveytQueryResponse::fromRaw($raw, $orderId);
        if ($response->success && $request->amount !== null) {
            $queryAmount = KuveytQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('Kuveyt query amount does not match.', $raw);
            }
        }

        if (!$response->success && !in_array($response->status, ['cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Kuveyt query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $sale = $this->lookupSale($orderId, CancelException::class);
        $currency = strtoupper(trim((string) ($this->config['currency'] ?? 'TRY'))) ?: 'TRY';
        $raw = $this->postSoap('SaleReversal', KuveytApiRequest::soap(
            'SaleReversal',
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $orderId,
            $currency,
            $sale['amount'],
            $sale['remoteOrderId'],
            $sale['rrn'],
            $sale['stan'],
            $sale['authCode'],
            $this->hash,
        ));
        $response = KuveytApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Kuveyt cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $sale = $this->lookupSale($orderId, RefundException::class);
        $amount = $request->amount ?? $sale['amount'];
        if ($amount <= 0) {
            throw new RefundException('Kuveyt refund amount must be greater than 0.');
        }
        if ($amount !== $sale['amount']) {
            throw new RefundException('Kuveyt full refund amount must match the remaining sale amount.');
        }

        $raw = $this->postSoap('DrawBack', KuveytApiRequest::soap(
            'DrawBack',
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $orderId,
            $request->currency,
            $amount,
            $sale['remoteOrderId'],
            $sale['rrn'],
            $sale['stan'],
            $sale['authCode'],
            $this->hash,
        ));
        $response = KuveytApiResponse::refund($raw, $orderId, false);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Kuveyt refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('Kuveyt refund amount must be greater than 0.');
        }
        $sale = $this->lookupSale($orderId, RefundException::class);
        if ($request->amount >= $sale['amount']) {
            throw new RefundException('Kuveyt partial refund amount must be less than the remaining sale amount.');
        }

        $raw = $this->postSoap('PartialDrawback', KuveytApiRequest::soap(
            'PartialDrawback',
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $orderId,
            $request->currency,
            $request->amount,
            $sale['remoteOrderId'],
            $sale['rrn'],
            $sale['stan'],
            $sale['authCode'],
            $this->hash,
        ));
        $response = KuveytApiResponse::refund($raw, $orderId, true);
        if (!$response instanceof PartialRefundResponse || !$response->success) {
            throw new RefundException($response->resultDetail ?: 'Kuveyt partial refund failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postXml(string $path, array $payload): array
    {
        $rawXml = $this->http->post(
            $this->endpoint('payment') . '/' . $path,
            KuveytXml::encode($payload),
            [
                'Content-Type' => 'text/xml; charset=utf-8',
                'Accept' => 'application/xml, text/xml, */*',
            ],
        );
        $decoded = KuveytXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    private function postSoap(string $operation, array $request): array
    {
        $rawXml = $this->http->postSoap(
            $this->endpoint('query'),
            KuveytXml::encodeSoap($operation, $request),
            'http://boa.net/BOA.Integration.VirtualPos/Service/IVirtualPosService/' . $operation,
        );
        $decoded = KuveytXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, remoteOrderId: string, rrn: ?string, stan: ?string, authCode: ?string}
     */
    private function lookupSale(string $orderId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(orderId: $orderId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'Kuveyt sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = KuveytQueryResponse::amount($query);
        $remoteOrderId = KuveytQueryResponse::remoteOrderId($query);
        if ($amount === null || $amount <= 0 || $remoteOrderId === null) {
            throw new $exception('Kuveyt sale identifiers could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'remoteOrderId' => $remoteOrderId,
            'rrn' => KuveytQueryResponse::rrn($query),
            'stan' => KuveytQueryResponse::stan($query),
            'authCode' => KuveytQueryResponse::authCode($query),
        ];
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $paymentUrl = trim((string) ($this->config['payment_url'] ?? $this->config['api_base_url'] ?? ''));
        $queryUrl = trim((string) ($this->config['query_url'] ?? ''));
        if ($paymentUrl !== '') {
            $endpoints['payment'] = rtrim($paymentUrl, '/');
        }
        if ($queryUrl !== '') {
            $endpoints['query'] = $queryUrl;
        }
        foreach (['payment', 'query'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function endpoint(string $key): string
    {
        $url = (string) ($this->endpoints[$key] ?? '');
        $this->assertHttps($url);

        return $url;
    }

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('Kuveyt config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for Kuveyt.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Kuveyt endpoints must use HTTPS.');
        }
    }
}
