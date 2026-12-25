<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Ticket;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Ticket\Support\TicketJson;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Hash\TicketHash;
use OmniPayment\Support\Http\HttpClient;

final class TicketGateway implements PaymentGatewayInterface, SupportsPaymentForm, SupportsQuery
{
    private HttpClient $http;

    private TicketHash $hash;

    private string $apiBase;

    private string $merchantNo;

    private string $terminalNo;

    private string $password;

    private string $hashKey;

    private int $serviceId;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantNo = $this->required(['merchant_no', 'merchant_code', 'merchantNo']);
        $this->terminalNo = $this->required(['terminal_no', 'terminal_code', 'terminalNo']);
        $this->password = $this->required(['password']);
        $this->hashKey = $this->required(['hash_key', 'hash']);
        $this->serviceId = (int) ($this->config['service_id'] ?? 1000);
        if ($this->serviceId <= 0) {
            $this->serviceId = 1000;
        }

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $override = trim((string) ($this->config['api_base_url'] ?? $this->config['base_url'] ?? ''));
        $this->apiBase = rtrim($override !== '' ? $override : (string) ($endpoints[$mode]['api'] ?? ''), '/');
        $this->assertHttps($this->apiBase);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->hash = new TicketHash();
    }

    public function name(): string
    {
        return 'ticket';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $successUrl = $this->successUrl();
        $errorUrl = $this->failureUrl();
        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($this->reference($request->order?->id, $request->transactionId, PaymentException::class), $request->order?->description),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: TicketJson::stringOrNull($form->fields['Id'] ?? null),
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Ticket payment page is ready; collection completes after Inquiry.',
            raw: [
                'action' => $form->action,
                'html' => $form->html,
                'fields' => $form->fields,
                'Id' => $form->fields['Id'] ?? null,
                'ReferenceId' => $form->orderId,
            ],
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $this->assertTry($request->currency, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Ticket amount must be greater than 0.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->errorUrl, 'errorUrl');

        $reference = $this->reference($request->order->id, null, PaymentException::class);
        $amount = (string) $request->amount;
        $postUrl = trim((string) ($this->config['result_post_url'] ?? '')) ?: $request->successUrl;
        $this->assertHttpsUrl($postUrl, 'result_post_url');

        $raw = $this->post('api/Sales/Start', [
            'SalesReferenceId' => (int) $reference,
            'ReferenceId' => (int) $reference,
            'ServiceId' => $this->serviceId,
            'TransactionAmount' => $request->amount,
            'UserAccountId' => '',
            'CardToken' => '',
            'ResultPostUrl' => $postUrl,
            'ResultSuccessUrl' => $request->successUrl,
            'ResultFailUrl' => $request->errorUrl,
            'Hash' => $this->startHash($reference, $amount),
        ]);

        $id = TicketJson::stringOrNull($raw['Id'] ?? null);
        $url = TicketJson::stringOrNull($raw['VposSalesUrl'] ?? null);
        if (!TicketJson::success($raw) || $id === null || $url === null || !TicketJson::isSalesUrl($url)) {
            throw new PaymentException(TicketJson::message($raw) ?: 'Ticket payment could not be started.', TicketJson::sanitize($raw));
        }

        $html = '<script>location.href=' . json_encode($url, JSON_THROW_ON_ERROR) . ';</script>';

        return new PaymentFormResponse(
            action: $url,
            html: $html,
            fields: [
                'Id' => $id,
                'ReferenceId' => $reference,
                'SalesReferenceId' => $reference,
            ],
            orderId: $reference,
            amount: $request->amount,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $reference = $this->reference($request->orderId, null, VerificationException::class);
        $saleId = TicketJson::stringOrNull($request->requestId);
        if ($saleId === null) {
            throw new VerificationException('Ticket Inquiry requires the Start Id in requestId.');
        }

        try {
            $query = $this->query(new QueryRequest(
                transactionId: $saleId,
                orderId: $reference,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Ticket Inquiry did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return new PaymentResponse(
            success: $query->success,
            status: $query->pending ? TransactionStatus::Pending : ($query->success ? TransactionStatus::Paid : TransactionStatus::Failed),
            transactionId: $saleId,
            orderId: $reference,
            authCode: null,
            rrn: null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $reference = $this->reference($request->orderId, null, QueryException::class);
        $saleId = TicketJson::stringOrNull($request->transactionId);
        if ($saleId === null) {
            throw new QueryException('Ticket query requires transactionId as the Start Id.');
        }

        $raw = $this->post('api/Sales/Inquiry', [
            'SalesReferenceId' => (int) $reference,
            'ReferenceId' => (int) $reference,
            'Id' => ctype_digit($saleId) ? (int) $saleId : $saleId,
        ]);

        $expected = [
            'SalesReferenceId' => $reference,
            'ReferenceId' => $reference,
            'Id' => $saleId,
        ];
        if ($request->amount !== null) {
            $expected['TransactionAmount'] = (string) $request->amount;
        }
        foreach ($expected as $field => $value) {
            if (array_key_exists($field, $raw) && (!is_scalar($raw[$field]) || (string) $raw[$field] !== $value)) {
                throw new QueryException('Ticket sale details do not match.', TicketJson::sanitize($raw));
            }
        }

        $paid = TicketJson::paid($raw);

        return new QueryResponse(
            success: $paid,
            resultCode: TicketJson::stringOrNull($raw['Status'] ?? null),
            resultDetail: TicketJson::message($raw),
            transactions: [TicketJson::sanitize($raw)],
            raw: TicketJson::sanitize($raw),
            pending: false,
            status: $paid ? 'paid' : 'failed',
        );
    }

    private function startHash(string $reference, string $amount): string
    {
        return $this->hash->generateFrom([
            $this->merchantNo,
            $this->terminalNo,
            $this->password,
            $reference,
            $reference,
            (string) $this->serviceId,
            $amount,
            $this->hashKey,
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function post(string $path, array $fields): array
    {
        $url = $this->apiBase . '/' . ltrim($path, '/');
        $this->assertHttps($url);
        $payload = [
            'MerchantNo' => ctype_digit($this->merchantNo) ? (int) $this->merchantNo : $this->merchantNo,
            'TerminalNo' => ctype_digit($this->terminalNo) ? (int) $this->terminalNo : $this->terminalNo,
            'Password' => $this->password,
        ] + $fields;

        try {
            $raw = $this->http->post($url, json_encode($payload, JSON_THROW_ON_ERROR), [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);
        } catch (GatewayException $e) {
            throw new GatewayException('Ticket request failed.', $e->context(), previous: $e);
        }

        return TicketJson::decode($raw);
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function reference(?string $primary, ?string $fallback, string $exception): string
    {
        $value = trim((string) ($primary ?: $fallback ?: ''));
        if ($value === '' || !ctype_digit($value)) {
            throw new $exception('Ticket ReferenceId must be a numeric order.id.');
        }

        return $value;
    }

    private function successUrl(): string
    {
        $url = trim((string) ($this->config['success_url'] ?? ''));
        if ($url === '') {
            throw new PaymentException('Ticket pay() requires config success_url; otherwise use createPaymentForm().');
        }

        return $url;
    }

    private function failureUrl(): string
    {
        $url = trim((string) ($this->config['error_url'] ?? $this->config['failure_url'] ?? $this->successUrl()));

        return $url;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function assertTry(string $currency, string $exception): void
    {
        $code = strtoupper(trim($currency));
        if ($code !== '' && $code !== 'TRY' && $code !== 'TL') {
            throw new $exception('Ticket payments support TRY only.');
        }
    }

    /**
     * @param list<string> $keys
     */
    private function required(array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($this->config[$key]) && trim((string) $this->config[$key]) !== '') {
                return trim((string) $this->config[$key]);
            }
        }

        throw new GatewayException('Ticket config [' . $keys[0] . '] is required.');
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Ticket endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Ticket {$field} must use HTTPS.");
        }
    }
}
