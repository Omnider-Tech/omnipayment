<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Setcard;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Gateways\Setcard\Requests\CallbackRequest as SetcardCallbackRequest;
use OmniPayment\Gateways\Setcard\Requests\PaymentFormRequest as SetcardPaymentFormRequest;
use OmniPayment\Gateways\Setcard\Requests\PaymentRequest as SetcardPaymentRequest;
use OmniPayment\Gateways\Setcard\Requests\QueryDetailedRequest as SetcardQueryDetailedRequest;
use OmniPayment\Gateways\Setcard\Requests\QueryRequest as SetcardQueryRequest;
use OmniPayment\Gateways\Setcard\Requests\RefundRequest as SetcardRefundRequest;
use OmniPayment\Gateways\Setcard\Requests\ReversalRequest as SetcardReversalRequest;
use OmniPayment\Gateways\Setcard\Responses\CallbackResponse as SetcardCallbackResponse;
use OmniPayment\Gateways\Setcard\Responses\PaymentFormResponse as SetcardPaymentFormResponse;
use OmniPayment\Gateways\Setcard\Responses\PaymentResponse as SetcardPaymentResponse;
use OmniPayment\Gateways\Setcard\Responses\QueryDetailedResponse as SetcardQueryDetailedResponse;
use OmniPayment\Gateways\Setcard\Responses\QueryResponse as SetcardQueryResponse;
use OmniPayment\Gateways\Setcard\Responses\RefundResponse as SetcardRefundResponse;
use OmniPayment\Gateways\Setcard\Responses\ReversalResponse as SetcardReversalResponse;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Support\Hash\SetcardHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class SetcardGateway implements PaymentGatewayInterface, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsReversal, SupportsPaymentForm
{
    private HttpClient $http;

    private SetcardHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        foreach (['merchant_id', 'terminal_id', 'store_key'] as $required) {
            if (!isset($this->config[$required]) || trim((string) $this->config[$required]) === '') {
                throw new GatewayException("Setcard config [{$required}] is required.");
            }
        }

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';

        $this->http = new HttpClient($options);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new SetcardHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'setcard';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $payload = SetcardPaymentRequest::createQr(
            $request,
            (string) $this->config['merchant_id'],
            (string) $this->config['terminal_id'],
            (string) $this->config['store_key'],
            (int) ($this->config['channel'] ?? 2),
            $this->hash,
        );

        $raw = $this->postJson('create_qr', $payload);
        $response = SetcardPaymentResponse::fromCreateQr($raw, (string) $payload['Orderid']);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Setcard QR code could not be created.', $raw);
        }

        return $response;
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $fields = SetcardPaymentFormRequest::fields(
            $request,
            (string) $this->config['merchant_id'],
            (string) $this->config['terminal_id'],
            (string) $this->config['store_key'],
            $this->hash,
        );

        $action = (string) ($this->endpoints['web_gate'] ?? '');
        $this->assertHttps($action);

        return SetcardPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['orderid'],
            $request->amount,
            $this->formBuilder,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $callback = SetcardCallbackRequest::fromVerifyRequest($request);
        SetcardCallbackResponse::assertApprovedHash(
            $callback,
            (string) $this->config['merchant_id'],
            (string) $this->config['terminal_id'],
            (string) $this->config['store_key'],
            $this->hash,
        );

        $query = $this->query(new QueryRequest(
            orderId: $callback->orderId,
            amount: $request->amount,
        ));

        return SetcardCallbackResponse::fromQuery($callback, $query, $request->amount);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $payload = SetcardQueryRequest::orderQuery(
            $request,
            (string) $this->config['merchant_id'],
            (string) $this->config['terminal_id'],
            (string) $this->config['store_key'],
            $this->hash,
        );

        $raw = $this->postJson('order_query', $payload);
        $response = SetcardQueryResponse::fromOrderQuery($raw, $payload['orderid']);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'Setcard OrderQuery failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $payload = SetcardQueryDetailedRequest::orderQueryDetailed(
            $request,
            (string) $this->config['merchant_id'],
            (string) $this->config['terminal_id'],
            (string) $this->config['store_key'],
            $this->hash,
        );

        $raw = $this->postJson('order_query_detailed', $payload);
        $response = SetcardQueryDetailedResponse::fromOrderQueryDetailed($raw, $payload['Orderid']);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'Setcard OrderQueryDetailed failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $payload = SetcardRefundRequest::cancel(
            $request,
            (string) $this->config['store_key'],
            $this->hash,
        );

        $raw = $this->postJson('cancel', $payload);
        $response = SetcardRefundResponse::fromCancel($raw, $payload['OrderId']);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Setcard refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $payload = SetcardRefundRequest::partialCancel(
            $request,
            (string) $this->config['store_key'],
            $this->hash,
        );

        $raw = $this->postJson('partial_cancel', $payload);
        $response = SetcardRefundResponse::fromPartialCancel($raw, $payload['OrderId']);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Setcard partial refund failed.', $raw);
        }

        return $response;
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $payload = SetcardReversalRequest::reversal(
            $request,
            (string) $this->config['store_key'],
            $this->hash,
        );

        $raw = $this->postJson('reversal', $payload);
        $response = SetcardReversalResponse::fromReversal($raw, $payload['OrderId']);
        if (!$response->success) {
            throw new ReversalException($response->resultDetail ?: 'Setcard reversal failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $endpoint, array $payload): array
    {
        $url = $this->endpoints[$endpoint] ?? '';
        $this->assertHttps($url);

        $decoded = $this->http->postJson($url, $payload);
        if (array_is_list($decoded)) {
            throw new GatewayException('Setcard returned invalid JSON.', ['body' => $decoded]);
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));
        $paymentBase = trim((string) ($this->config['payment_base_url'] ?? ''));
        $webGate = trim((string) ($this->config['web_gate_url'] ?? ''));

        if ($apiBase !== '') {
            $endpoints['api'] = $this->withTrailingSlash($apiBase);
            $endpoints['order_query'] = $this->methodUrl($apiBase, 'OrderQuery');
            $endpoints['order_query_detailed'] = $this->methodUrl($apiBase, 'OrderQueryDetailed');
            $endpoints['reversal'] = $this->methodUrl($apiBase, 'ReversalTransaction');
            $endpoints['cancel'] = $this->methodUrl($apiBase, 'CancelTransaction');
            $endpoints['partial_cancel'] = $this->methodUrl($apiBase, 'PartialCancelTransaction');
        }

        if ($paymentBase !== '') {
            $endpoints['payment'] = $this->withTrailingSlash($paymentBase);
            $endpoints['create_qr'] = $this->methodUrl($paymentBase, 'CreateQRCode');
        }

        if ($webGate !== '') {
            $endpoints['web_gate'] = $webGate;
        }

        foreach (['api', 'payment', 'create_qr', 'order_query', 'order_query_detailed', 'reversal', 'cancel', 'partial_cancel'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        if (($endpoints['web_gate'] ?? '') !== '') {
            $this->assertHttps((string) $endpoints['web_gate']);
        }

        return $endpoints;
    }

    private function methodUrl(string $base, string $method): string
    {
        return rtrim($base, '/') . '/' . $method;
    }

    private function withTrailingSlash(string $url): string
    {
        return rtrim($url, '/') . '/';
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Setcard endpoints must use HTTPS.');
        }
    }
}
