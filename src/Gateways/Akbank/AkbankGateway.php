<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Akbank;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Akbank\Requests\CallbackRequest as AkbankCallbackRequest;
use OmniPayment\Gateways\Akbank\Requests\CancelRequest as AkbankCancelRequest;
use OmniPayment\Gateways\Akbank\Requests\PaymentFormRequest as AkbankPaymentFormRequest;
use OmniPayment\Gateways\Akbank\Requests\QueryRequest as AkbankQueryRequest;
use OmniPayment\Gateways\Akbank\Requests\RefundRequest as AkbankRefundRequest;
use OmniPayment\Gateways\Akbank\Responses\ApiResponse as AkbankApiResponse;
use OmniPayment\Gateways\Akbank\Responses\CallbackResponse as AkbankCallbackResponse;
use OmniPayment\Gateways\Akbank\Responses\PaymentFormResponse as AkbankPaymentFormResponse;
use OmniPayment\Gateways\Akbank\Responses\QueryResponse as AkbankQueryResponse;
use OmniPayment\Gateways\Akbank\Support\AkbankJson;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\AkbankHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class AkbankGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm
{
    private HttpClient $http;

    private AkbankHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantSafeId;

    private string $terminalSafeId;

    private string $secretKey;

    private ?string $subMerchantId;

    private string $lang;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantSafeId = $this->requiredId('merchant_safe_id', 'merchantSafeId');
        $this->terminalSafeId = $this->requiredId('terminal_safe_id', 'terminalSafeId');
        $this->secretKey = $this->requiredSecret();
        $subMerchantId = trim((string) ($this->config['sub_merchant_id'] ?? $this->config['subMerchantId'] ?? ''));
        $this->subMerchantId = $subMerchantId !== '' ? $subMerchantId : null;
        $this->lang = strtoupper(trim((string) ($this->config['lang'] ?? 'TR'))) ?: 'TR';

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new AkbankHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'akbank';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        AkbankPaymentFormRequest::requireCurrency($request->currency);

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Akbank pay() requires config success_url and error_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Akbank pay().');
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
            customerEmail: $request->customer?->email,
        ), $request->installment);

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Akbank 3D Pay Hosting form is ready; collection completes after callback verification.',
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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null): PaymentFormResponse
    {
        $fields = AkbankPaymentFormRequest::fields(
            $request,
            $this->merchantSafeId,
            $this->terminalSafeId,
            $this->secretKey,
            $this->lang,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $this->subMerchantId,
            $this->hash,
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return AkbankPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['orderId'],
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

            return AkbankCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = AkbankCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified(
            $this->secretKey,
            $this->merchantSafeId,
            $this->terminalSafeId,
            trim($request->orderId),
            $request->amount,
            $this->hash,
        );

        if (!$callback->isApproved()) {
            return AkbankCallbackResponse::failed($callback, trim($request->orderId));
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Akbank query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return AkbankCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = AkbankQueryRequest::orderId($request);
        $raw = $this->postApi(AkbankQueryRequest::payload(
            $this->merchantSafeId,
            $this->terminalSafeId,
            $orderId,
            $this->subMerchantId,
        ));

        if (!AkbankJson::isReadable($raw)) {
            throw new QueryException('Akbank query response is unreadable; the result is uncertain.', $raw);
        }

        $response = AkbankQueryResponse::fromRaw($raw, $orderId);
        if ($response->success && $request->amount !== null) {
            $saleAmount = AkbankQueryResponse::saleAmount($response);
            if ($saleAmount !== null && $saleAmount !== $request->amount) {
                throw new QueryException('Akbank query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Akbank query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = AkbankCancelRequest::orderId($request);
        $raw = $this->postApi(AkbankCancelRequest::payload(
            $this->merchantSafeId,
            $this->terminalSafeId,
            $orderId,
            $this->subMerchantId,
        ));

        if (!AkbankJson::isReadable($raw)) {
            throw new CancelException('Akbank cancel response is unreadable; the result is uncertain.', $raw);
        }

        $response = AkbankApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Akbank cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        if (AkbankCurrency::tryFromRequest($request->currency) === null) {
            throw new RefundException("Akbank currency [{$request->currency}] is not supported.");
        }

        $orderId = AkbankRefundRequest::fromRefund($request);
        $remaining = $this->remainingAmount($orderId);
        $amount = $request->amount ?? $remaining;

        AkbankRefundRequest::assertPositiveAmount($amount);
        if ($amount !== $remaining) {
            throw new RefundException('Akbank full refund amount must match the remaining sale amount.');
        }

        return $this->sendRefund($orderId, $amount, $request->currency, false);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        if (AkbankCurrency::tryFromRequest($request->currency) === null) {
            throw new RefundException("Akbank currency [{$request->currency}] is not supported.");
        }

        $orderId = AkbankRefundRequest::fromPartial($request);
        AkbankRefundRequest::assertPositiveAmount($request->amount);
        $remaining = $this->remainingAmount($orderId);
        if ($request->amount >= $remaining) {
            throw new RefundException('Akbank partial refund amount must be less than the remaining sale amount.');
        }

        $response = $this->sendRefund($orderId, $request->amount, $request->currency, true);
        if (!$response instanceof PartialRefundResponse) {
            throw new RefundException('Akbank partial refund failed.');
        }

        return $response;
    }

    private function remainingAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $remaining = AkbankQueryResponse::remainingAmount($query);
        if ($remaining <= 0) {
            throw new RefundException('Akbank sale has no remaining refundable amount.', $query->raw);
        }

        return $remaining;
    }

    private function sendRefund(string $orderId, int $amount, string $currency, bool $partial): RefundResponse|PartialRefundResponse
    {
        $raw = $this->postApi(AkbankRefundRequest::payload(
            $this->merchantSafeId,
            $this->terminalSafeId,
            $orderId,
            $amount,
            $currency,
            $this->subMerchantId,
        ));

        if (!AkbankJson::isReadable($raw)) {
            throw new RefundException('Akbank refund response is unreadable; the result is uncertain.', $raw);
        }

        $response = $partial
            ? AkbankApiResponse::partialRefund($raw, $orderId)
            : AkbankApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Akbank refund failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postApi(array $payload): array
    {
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);

        $json = AkbankJson::encode($payload);
        $raw = $this->http->post($url, $json, [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'auth-hash' => $this->hash->generate($json, $this->secretKey),
        ]);

        $decoded = AkbankJson::decode($raw);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $raw];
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

    private function requiredId(string $snake, string $camel): string
    {
        $value = trim((string) ($this->config[$snake] ?? $this->config[$camel] ?? ''));
        if ($value === '') {
            throw new GatewayException("Akbank config [{$snake}] is required.");
        }

        if (strlen($value) !== 32) {
            throw new GatewayException("Akbank config [{$snake}] must be 32 characters.");
        }

        return $value;
    }

    private function requiredSecret(): string
    {
        $value = trim((string) ($this->config['secret_key'] ?? $this->config['secretKey'] ?? ''));
        if ($value === '') {
            throw new GatewayException('Akbank config [secret_key] is required.');
        }

        return $value;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Akbank endpoints must use HTTPS.');
        }
    }
}
