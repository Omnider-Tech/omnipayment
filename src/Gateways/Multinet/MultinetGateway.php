<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Multinet;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Multinet\Requests\CallbackRequest as MultinetCallbackRequest;
use OmniPayment\Gateways\Multinet\Requests\PaymentFormRequest as MultinetPaymentFormRequest;
use OmniPayment\Gateways\Multinet\Requests\QueryRequest as MultinetQueryRequest;
use OmniPayment\Gateways\Multinet\Requests\RefundRequest as MultinetRefundRequest;
use OmniPayment\Gateways\Multinet\Requests\ReversalRequest as MultinetReversalRequest;
use OmniPayment\Gateways\Multinet\Responses\CallbackResponse as MultinetCallbackResponse;
use OmniPayment\Gateways\Multinet\Responses\PaymentFormResponse as MultinetPaymentFormResponse;
use OmniPayment\Gateways\Multinet\Responses\QueryResponse as MultinetQueryResponse;
use OmniPayment\Gateways\Multinet\Responses\RefundResponse as MultinetRefundResponse;
use OmniPayment\Gateways\Multinet\Responses\ReversalResponse as MultinetReversalResponse;
use OmniPayment\Gateways\Multinet\Support\MultinetAmount;
use OmniPayment\Gateways\Multinet\Support\MultinetIds;
use OmniPayment\Gateways\Multinet\Support\MultinetJson;
use OmniPayment\Gateways\Multinet\Support\MultinetTokens;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\MultinetHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class MultinetGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsReversal, SupportsPaymentForm
{
    private HttpClient $http;

    private MultinetHash $hash;

    private ThreeDFormBuilder $formBuilder;

    private MultinetTokens $tokens;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $terminalId;

    private string $saltKey;

    private string $merchantProductId;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        foreach (['merchant_id', 'terminal_id', 'salt_key'] as $required) {
            if (!isset($this->config[$required]) || trim((string) $this->config[$required]) === '') {
                throw new GatewayException("Multinet config [{$required}] is required.");
            }
        }

        $staticToken = trim((string) ($this->config['token'] ?? ''));
        if ($staticToken === '') {
            foreach (['app_token', 'email', 'password'] as $required) {
                if (!isset($this->config[$required]) || trim((string) $this->config[$required]) === '') {
                    throw new GatewayException("Multinet config [{$required}] is required when token is not set.");
                }
            }
        }

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new MultinetHash();
        $this->formBuilder = new ThreeDFormBuilder();
        $this->tokens = new MultinetTokens($this->http, $this->endpoints, $this->config);
        $this->merchantId = MultinetIds::padMerchantId((string) $this->config['merchant_id']);
        $this->terminalId = trim((string) $this->config['terminal_id']);
        $this->saltKey = (string) $this->config['salt_key'];
        $this->merchantProductId = trim((string) ($this->config['merchant_product_id'] ?? '142'));
        if ($this->merchantProductId === '') {
            $this->merchantProductId = '142';
        }
    }

    public function name(): string
    {
        return 'multinet';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Multinet payments support TRY only.');
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Multinet pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            $orderId = MultinetIds::uuid();
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
            customerEmail: $request->customer?->email,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Multinet 3D form is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->action,
                'fields' => $form->fields,
                'html' => $form->html,
                'requestId' => $form->fields['requestId'] ?? null,
                'transferClientRequestRefNo' => $form->fields['transferClientRequestRefNo'] ?? $form->orderId,
                'amount' => MultinetAmount::format($form->amount),
            ],
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $fields = MultinetPaymentFormRequest::fields(
            $request,
            $this->merchantId,
            $this->terminalId,
            $this->saltKey,
            $this->tokens->userToken(),
            $this->merchantProductId,
            $this->hash,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return MultinetPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['transferClientRequestRefNo'],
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

            return MultinetCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = MultinetCallbackRequest::fromVerifyRequest($request);
        $callback->assertApproved($this->saltKey, $this->hash);

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Multinet query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return MultinetCallbackResponse::fromCallback($callback, $request->orderId, $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $reference = MultinetQueryRequest::reference($request);
        $raw = $this->postRest('query', MultinetQueryRequest::payload(
            $this->tokens->userToken(),
            $this->merchantId,
            $this->terminalId,
            $reference['type'],
            $reference['refNo'],
        ));

        $response = MultinetQueryResponse::fromRaw($raw, $reference['orderId']);
        if ($response->success && $request->amount !== null) {
            $queryAmount = $response->transactions[0]['amount'] ?? null;
            if (is_int($queryAmount) && abs($queryAmount) !== $request->amount) {
                throw new QueryException('Multinet query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'Multinet query failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        MultinetRefundRequest::assertRefundRequest($request);
        $sale = $this->requirePaidSale($request->referenceTransactionId, $request->orderId);
        MultinetRefundRequest::assertFullAmount($request->amount, $sale['amount']);

        if ($sale['cancelable']) {
            $reason = '2';
            $status = TransactionStatus::Cancelled;
        } elseif ($sale['refundable']) {
            $reason = '4';
            $status = TransactionStatus::Refunded;
        } else {
            throw new RefundException('Multinet sale is neither cancelable nor refundable.', $sale['raw']);
        }

        $response = $this->rollbackSale($sale, $reason, $status);
        if (!$response->success && $reason === '2' && $sale['refundable']) {
            $response = $this->rollbackSale($sale, '4', TransactionStatus::Refunded);
        }

        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Multinet refund failed.', $response->raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $amount = MultinetRefundRequest::partialAmount($request);
        $sale = $this->requirePaidSale($request->referenceTransactionId, $request->orderId);
        if (!$sale['refundable']) {
            throw new RefundException('Multinet sale is not refundable.', $sale['raw']);
        }

        if ($sale['amount'] !== null && $request->amount >= $sale['amount']) {
            throw new RefundException('Multinet partial refund amount must be less than the sale amount.');
        }

        $payload = MultinetRefundRequest::payload(
            $this->tokens->userToken(),
            $this->merchantId,
            $this->terminalId,
            $this->saltKey,
            '9',
            $sale['type'],
            $sale['refNo'],
            $amount,
            'partial refund',
            $this->hash,
        );

        $raw = $this->postRest('rollback', $payload);
        $response = MultinetRefundResponse::fromPartial($raw, $payload, $sale['orderId'], $this->saltKey, $this->hash);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Multinet partial refund failed.', $raw);
        }

        return $response;
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $clientRef = MultinetReversalRequest::clientRef($request);
        $payload = MultinetReversalRequest::payload(
            $this->tokens->userToken(),
            $this->merchantId,
            $this->terminalId,
            $this->saltKey,
            $clientRef,
            $this->hash,
        );

        $raw = $this->postRest('rollback', $payload);
        $response = MultinetReversalResponse::fromRollback($raw, $payload, $clientRef, $this->saltKey, $this->hash);
        if (!$response->success) {
            throw new ReversalException($response->resultDetail ?: 'Multinet reversal failed.', $raw);
        }

        return $response;
    }

    /**
     * @return array{type: int, refNo: string, orderId: ?string, amount: ?int, cancelable: bool, refundable: bool, raw: array<string, mixed>}
     */
    private function requirePaidSale(string $referenceTransactionId, ?string $orderId): array
    {
        $reference = MultinetRefundRequest::reference($referenceTransactionId, $orderId);
        $query = $this->query(new QueryRequest(
            transactionId: $reference['type'] === 2 ? $reference['refNo'] : '',
            orderId: $reference['orderId'],
        ));

        if (!$query->success) {
            throw new RefundException($query->resultDetail ?: 'Multinet sale was not found for refund.', $query->raw);
        }

        $row = $query->transactions[0] ?? [];

        return [
            'type' => $reference['type'],
            'refNo' => $reference['refNo'],
            'orderId' => is_string($row['orderId'] ?? null) ? $row['orderId'] : $reference['orderId'],
            'amount' => isset($row['amount']) && is_int($row['amount']) ? abs($row['amount']) : null,
            'cancelable' => (bool) ($row['cancelable'] ?? false),
            'refundable' => (bool) ($row['isRefundable'] ?? false),
            'raw' => $query->raw,
        ];
    }

    /**
     * @param array{type: int, refNo: string, orderId: ?string, amount: ?int, cancelable: bool, refundable: bool, raw: array<string, mixed>} $sale
     */
    private function rollbackSale(array $sale, string $reason, TransactionStatus $status): RefundResponse
    {
        $payload = MultinetRefundRequest::payload(
            $this->tokens->userToken(),
            $this->merchantId,
            $this->terminalId,
            $this->saltKey,
            $reason,
            $sale['type'],
            $sale['refNo'],
            MultinetRefundRequest::fullRefundAmount(),
            $reason === '2' ? 'cancel' : 'refund',
            $this->hash,
        );

        $raw = $this->postRest('rollback', $payload);

        return MultinetRefundResponse::fromRollback(
            $raw,
            $payload,
            $sale['orderId'],
            $this->saltKey,
            $this->hash,
            $status,
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postRest(string $endpoint, array $payload): array
    {
        $raw = $this->postJson($endpoint, $payload);
        if (MultinetJson::resultCode($raw) !== '20001' || $this->tokens->usesStaticToken()) {
            return $raw;
        }

        $this->tokens->invalidate();
        $payload['appToken'] = $this->tokens->userToken();

        return $this->postJson($endpoint, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<mixed>
     */
    private function postJson(string $endpoint, array $payload): array
    {
        $url = $this->endpoints[$endpoint] ?? '';
        $this->assertHttps($url);

        $decoded = $this->http->postJson($url, $payload);
        if (array_is_list($decoded)) {
            throw new GatewayException('Multinet returned invalid JSON.', ['body' => $decoded]);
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
            $base = rtrim($apiBase, '/');
            $endpoints['api'] = $base;
            $endpoints['login'] = $base . '/RegisterService/Login';
            $endpoints['refresh'] = $base . '/RegisterService/RefreshToken';
            $endpoints['query'] = $base . '/OnlinePaymentService/GetValidTransactionInfo';
            $endpoints['rollback'] = $base . '/OnlinePaymentService/RollbackWithSign';
        }

        foreach (['payment', 'api', 'login', 'refresh', 'query', 'rollback'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Multinet endpoints must use HTTPS.');
        }
    }
}
