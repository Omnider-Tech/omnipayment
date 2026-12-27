<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Sipay;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Sipay\Support\SipayJson;
use OmniPayment\Models\Card;
use OmniPayment\Models\Customer;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\SipayHash;
use OmniPayment\Support\Http\HttpClient;

final class SipayGateway implements
    PaymentGatewayInterface,
    SupportsThreeD,
    SupportsPaymentForm,
    SupportsQuery,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPreAuth,
    SupportsCapture,
    SupportsInstallmentQuery
{
    private HttpClient $http;

    private SipayHash $hash;

    private string $apiBase;

    private string $appId;

    private string $appSecret;

    private string $merchantKey;

    private string $appLang;

    private ?string $token = null;

    private int $tokenExpiresAt = 0;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->appId = $this->required('app_id', 'appId');
        $this->appSecret = $this->required('app_secret', 'appSecret', 'secret_key');
        $this->merchantKey = $this->required('merchant_key', 'merchantKey');
        $this->appLang = strtolower(trim((string) ($this->config['app_lang'] ?? 'tr'))) ?: 'tr';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $override = trim((string) ($this->config['api_base_url'] ?? ''));
        $this->apiBase = rtrim($override !== '' ? $override : (string) ($catalog[$mode]['api'] ?? ''), '/');
        $this->assertHttps($this->apiBase);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->hash = new SipayHash();
    }

    public function name(): string
    {
        return 'sipay';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $invoiceId = $this->invoiceId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Sipay amount must be greater than 0.');
        }
        if ($request->card !== null && !empty($this->config['allow_non_secure'])) {
            return $this->nonSecure($request, $invoiceId, false);
        }
        if ($request->card !== null) {
            $html = $this->startThreeD(
                $request->card,
                $invoiceId,
                $request->amount,
                $request->currency,
                $request->installment,
                $this->successUrl(),
                $this->failureUrl(),
                $request->clientIp ?: $request->customer?->ip,
                $request->order?->description,
                false,
                $request->customer,
            );
            if (!is_string($html)) {
                throw new PaymentException(SipayJson::message($html) ?: 'Sipay 3D form could not be created.', SipayJson::sanitize($html));
            }

            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Pending,
                transactionId: null,
                orderId: $invoiceId,
                authCode: null,
                rrn: null,
                resultCode: null,
                resultDetail: 'Sipay 3D form is ready; collection completes after callback verification.',
                raw: ['html' => $html, 'invoiceId' => $invoiceId],
                installment: max(1, $request->installment),
            );
        }

        $buyer = null;
        if ($request->customer?->name) {
            $parts = $this->splitName($request->customer->name);
            $buyer = ['name' => $parts[0], 'surname' => $parts[1]];
        }
        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($invoiceId, $request->order?->description),
            successUrl: $this->successUrl(),
            errorUrl: $this->failureUrl(),
            currency: $request->currency,
            clientIp: $request->clientIp ?: $request->customer?->ip,
            customerEmail: $request->customer?->email,
            buyer: $buyer,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: SipayJson::stringOrNull($form->fields['order_id'] ?? null),
            orderId: $invoiceId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Sipay payment form is ready; collection completes after callback verification.',
            raw: ['action' => $form->action, 'html' => $form->html, 'fields' => $form->fields],
            installment: max(1, $request->installment),
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $invoiceId = $this->invoiceId($request->order?->id, $request->verifyEnrollmentRequestId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Sipay amount must be greater than 0.');
        }
        $raw = $this->startThreeD($request->card, $invoiceId, $request->amount, $request->currency, $request->installment, $request->successUrl, $request->failureUrl, $request->clientIp, $request->order?->description, false);
        if (is_string($raw)) {
            return new ThreeDFormResponse(
                enrolled: true,
                status: 'pending',
                acsUrl: null,
                paReq: null,
                md: $invoiceId,
                verifyEnrollmentRequestId: $invoiceId,
                html: $raw,
                raw: ['html' => true],
            );
        }

        throw new PaymentException(SipayJson::message($raw) ?: 'Sipay 3D form could not be created.', SipayJson::sanitize($raw));
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payload = $request->payload;
        $received = (string) ($payload['hash_key'] ?? '');
        $webhook = $this->isSaleWebhook($payload);
        $ok = $this->hash->verify($webhook ? [
            $this->payloadString($payload, 'status'),
            $this->payloadString($payload, 'total'),
            $this->payloadString($payload, 'invoice_id'),
            $this->payloadString($payload, 'order_id'),
            $this->payloadString($payload, 'currency_code'),
        ] : [
            $this->payloadString($payload, 'payment_status'),
            $this->payloadString($payload, 'total'),
            $this->payloadString($payload, 'invoice_id'),
            $this->payloadString($payload, 'order_id'),
            $this->payloadString($payload, 'currency_code'),
        ], $received, $this->appSecret);
        if (!$ok) {
            throw new VerificationException('Sipay callback hash is invalid.', $payload);
        }

        $success = $webhook
            ? strtolower($this->payloadString($payload, 'status')) === 'completed'
            : (string) ($payload['payment_status'] ?? '') === '1';
        if ($success && !$webhook && $this->completedByMerchant()) {
            $complete = $this->completePayment(
                (string) ($payload['invoice_id'] ?? $request->verifyEnrollmentRequestId),
                (string) ($payload['order_id'] ?? ''),
                'complete',
            );
            $success = SipayJson::statusCode($complete) === 100 || SipayJson::paid($complete);
            $payload = $payload + ['complete' => SipayJson::sanitize($complete)];
        }

        return new VerifyResponse(
            success: $success,
            status: $success ? 'paid' : 'failed',
            mdStatus: SipayJson::stringOrNull($payload['md_status'] ?? $payload['mdStatus'] ?? null),
            eci: null,
            cavv: null,
            mpiTransactionId: SipayJson::stringOrNull($payload['order_id'] ?? null),
            raw: SipayJson::sanitize($payload),
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $invoiceId = $this->invoiceId($request->order->id, null, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Sipay amount must be greater than 0.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->errorUrl, 'errorUrl');
        $total = SipayJson::amount($request->amount);
        $invoice = json_encode([
            'invoice_id' => $invoiceId,
            'invoice_description' => $request->order->description ?: $invoiceId,
            'total' => $total,
            'return_url' => $request->successUrl,
            'cancel_url' => $request->errorUrl,
            'items' => $this->items($request->amount, $request->order->description ?: $invoiceId, $request->basketItems),
            'bill_email' => $request->customerEmail ?: (string) ($this->config['bill_email'] ?? 'customer@example.com'),
            'bill_phone' => (string) ($this->config['bill_phone'] ?? '5555555555'),
            'response_method' => 'POST',
        ], JSON_THROW_ON_ERROR);
        $payload = [
            'merchant_key' => $this->merchantKey,
            'invoice' => $invoice,
            'currency_code' => SipayJson::currency($request->currency),
            'name' => (string) ($request->buyer['name'] ?? $this->config['customer_name'] ?? 'Customer'),
            'surname' => (string) ($request->buyer['surname'] ?? $this->config['customer_surname'] ?? 'Name'),
            'bill_email' => $request->customerEmail ?: (string) ($this->config['bill_email'] ?? 'customer@example.com'),
            'bill_phone' => (string) ($this->config['bill_phone'] ?? '5555555555'),
            'bill_address1' => (string) ($request->billingAddress['address'] ?? $this->config['bill_address1'] ?? 'Address'),
            'order_type' => 0,
            'app_lang' => $this->appLang,
        ];
        $raw = $this->postJson('/purchase/link', $payload);
        $link = SipayJson::stringOrNull($raw['link'] ?? SipayJson::data($raw)['link'] ?? null);
        if ($link === null || (empty($raw['status']) && SipayJson::statusCode($raw) !== 100)) {
            throw new PaymentException(SipayJson::message($raw) ?: 'Sipay payment link could not be created.', SipayJson::sanitize($raw));
        }
        $html = '<script>location.href=' . json_encode($link, JSON_THROW_ON_ERROR) . ';</script>';

        return new PaymentFormResponse(
            action: $link,
            html: $html,
            fields: ['order_id' => (string) ($raw['order_id'] ?? '')],
            orderId: $invoiceId,
            amount: $request->amount,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload !== []) {
            $verify = $this->verify(new VerifyRequest(
                payload: $request->payload,
                verifyEnrollmentRequestId: $request->orderId,
                amount: $request->amount,
                currency: $request->currency,
            ));
            if (!$verify->success) {
                return new PaymentResponse(
                    success: false,
                    status: TransactionStatus::Failed,
                    transactionId: $verify->mpiTransactionId,
                    orderId: $request->orderId,
                    authCode: SipayJson::stringOrNull($request->payload['auth_code'] ?? null),
                    rrn: SipayJson::stringOrNull($request->payload['host_reference_id'] ?? null),
                    resultCode: SipayJson::stringOrNull($request->payload['payment_status'] ?? null),
                    resultDetail: SipayJson::stringOrNull($request->payload['error'] ?? $request->payload['status_description'] ?? null),
                    raw: $verify->raw,
                );
            }
        }

        $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

        return new PaymentResponse(
            success: $query->success,
            status: $query->pending ? TransactionStatus::Pending : ($query->success ? TransactionStatus::Paid : TransactionStatus::Failed),
            transactionId: SipayJson::stringOrNull($query->transactions[0]['transaction_id'] ?? $query->transactions[0]['order_id'] ?? null),
            orderId: $request->orderId,
            authCode: null,
            rrn: SipayJson::stringOrNull($query->transactions[0]['ref_number'] ?? null),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $invoiceId = $this->invoiceId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->checkStatus($invoiceId);
        $status = strtolower((string) ($raw['transaction_status'] ?? ''));
        $pending = $status === 'pending' || SipayJson::statusCode($raw) === 69;
        $success = !$pending && $status === 'completed';

        return new QueryResponse(
            success: $success,
            resultCode: SipayJson::stringOrNull($raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            transactions: [SipayJson::sanitize($raw)],
            raw: SipayJson::sanitize($raw),
            pending: $pending,
            status: $pending ? 'pending' : ($success ? 'paid' : 'failed'),
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        return $this->refundAmount(
            $request->orderId ?: $request->referenceTransactionId,
            $request->amount,
            $request->currency,
            RefundResponse::class,
        );
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        return $this->refundAmount(
            $request->orderId ?: $request->referenceTransactionId,
            $request->amount,
            $request->currency,
            PartialRefundResponse::class,
        );
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $invoiceId = $this->invoiceId($request->referenceTransactionId, $request->transactionId, CancelException::class);
        $query = $this->checkStatus($invoiceId);
        $type = strtolower((string) ($query['transaction_type'] ?? ''));
        $preAuth = str_contains($type, 'pre');
        $raw = $preAuth
            ? $this->confirmPayment($invoiceId, 2, $this->queryAmountMinor($query))
            : $this->refundRequest($invoiceId, '0');
        $success = SipayJson::statusCode($raw) === 100;
        $response = new CancelResponse(
            success: $success,
            status: $success ? TransactionStatus::Cancelled : TransactionStatus::Failed,
            transactionId: SipayJson::stringOrNull($raw['order_no'] ?? null),
            orderId: $invoiceId,
            authCode: null,
            rrn: SipayJson::stringOrNull($raw['ref_no'] ?? $raw['ref_number'] ?? null),
            resultCode: SipayJson::stringOrNull($raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            raw: SipayJson::sanitize($raw),
        );
        if (!$success) {
            throw new CancelException($response->resultDetail ?: 'Sipay cancel failed.', $response->raw);
        }

        return $response;
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $invoiceId = $this->invoiceId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Sipay amount must be greater than 0.');
        }
        if ($request->card === null) {
            throw new PaymentException('Sipay preAuth() requires card.');
        }
        if (!empty($this->config['allow_non_secure'])) {
            $paid = $this->nonSecure(new PaymentRequest(
                amount: $request->amount,
                currency: $request->currency,
                card: $request->card,
                order: new Order($invoiceId, $request->order?->description),
                customer: $request->customer,
                clientIp: $request->clientIp,
                installment: $request->installment,
            ), $invoiceId, true);

            return new PreAuthResponse(
                success: $paid->success,
                status: $paid->success ? TransactionStatus::Authorized : TransactionStatus::Failed,
                transactionId: $paid->transactionId,
                orderId: $paid->orderId,
                authCode: $paid->authCode,
                rrn: $paid->rrn,
                resultCode: $paid->resultCode,
                resultDetail: $paid->resultDetail,
                raw: $paid->raw,
                installment: $paid->installment,
            );
        }

        $form = $this->startThreeD($request->card, $invoiceId, $request->amount, $request->currency, $request->installment, $this->successUrl(), $this->failureUrl(), $request->clientIp ?: $request->customer?->ip, $request->order?->description, true, $request->customer);
        if (!is_string($form)) {
            throw new PaymentException(SipayJson::message($form) ?: 'Sipay 3D pre-auth form could not be created.', SipayJson::sanitize($form));
        }

        return new PreAuthResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $invoiceId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Sipay 3D pre-auth form is ready; authorization completes after callback verification.',
            raw: ['html' => $form, 'invoiceId' => $invoiceId],
            installment: max(1, $request->installment),
        );
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $invoiceId = $this->invoiceId($request->referenceTransactionId, $request->transactionId, CaptureException::class);
        if ($request->amount <= 0) {
            throw new CaptureException('Sipay capture amount must be greater than 0.');
        }
        SipayJson::currency($request->currency);
        $raw = $this->confirmPayment($invoiceId, 1, $request->amount);
        $success = SipayJson::statusCode($raw) === 100;
        $response = new CaptureResponse(
            success: $success,
            status: $success ? TransactionStatus::Captured : TransactionStatus::Failed,
            transactionId: SipayJson::stringOrNull($raw['order_id'] ?? null),
            orderId: $invoiceId,
            authCode: null,
            rrn: null,
            resultCode: SipayJson::stringOrNull($raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            raw: SipayJson::sanitize($raw),
        );
        if (!$success) {
            throw new CaptureException($response->resultDetail ?: 'Sipay capture failed.', $response->raw);
        }

        return $response;
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $raw = $this->postJson('/api/getpos', [
            'credit_card' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'amount' => (float) SipayJson::amount($request->amount),
            'currency_code' => SipayJson::currency($request->currency),
            'merchant_key' => $this->merchantKey,
            'app_lang' => $this->appLang,
        ]);
        $success = SipayJson::statusCode($raw) === 100;
        $rows = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $match = null;
        foreach ($rows as $row) {
            if (is_array($row) && (int) ($row['installments_number'] ?? 0) === $request->installment) {
                $match = $row;
                break;
            }
        }
        $payable = $match['amount_to_be_paid'] ?? $match['payable_amount'] ?? null;

        return new InstallmentQueryResponse(
            success: $success,
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: is_numeric($payable) ? Currency::toMinor((string) $payable) : null,
            currency: $request->currency,
            transactionId: null,
            resultCode: SipayJson::stringOrNull($raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            raw: SipayJson::sanitize($raw),
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    private function nonSecure(PaymentRequest $request, string $invoiceId, bool $preAuth): PaymentResponse
    {
        if ($request->card === null) {
            throw new PaymentException('Sipay Non3D payment requires card.');
        }
        $payload = $this->cardPayload(
            $request->card,
            $invoiceId,
            $request->amount,
            $request->currency,
            $request->installment,
            $request->clientIp,
            $request->customer,
            $request->order?->description,
            $preAuth,
        );
        $raw = $this->postJson('/api/paySmart2D', $payload);
        $data = SipayJson::data($raw);
        $success = (string) ($data['payment_status'] ?? '') === '1';
        $response = new PaymentResponse(
            success: $success,
            status: $success ? ($preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid) : TransactionStatus::Failed,
            transactionId: SipayJson::stringOrNull($data['order_id'] ?? $data['order_no'] ?? null),
            orderId: $invoiceId,
            authCode: SipayJson::stringOrNull($data['auth_code'] ?? null),
            rrn: SipayJson::stringOrNull($data['host_reference_id'] ?? null),
            resultCode: SipayJson::stringOrNull($data['error_code'] ?? $raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            raw: SipayJson::sanitize($raw),
            installment: max(1, $request->installment),
        );
        if (!$success) {
            throw new PaymentException($response->resultDetail ?: 'Sipay payment failed.', $response->raw);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>|string
     */
    private function startThreeD(
        Card $card,
        string $invoiceId,
        int $amount,
        string $currency,
        int $installment,
        string $successUrl,
        string $failureUrl,
        ?string $clientIp,
        ?string $description,
        bool $preAuth,
        ?Customer $customer = null,
    ): array|string {
        $this->assertHttpsUrl($successUrl, 'successUrl');
        $this->assertHttpsUrl($failureUrl, 'failureUrl');
        $payload = $this->cardPayload($card, $invoiceId, $amount, $currency, $installment, $clientIp, $customer, $description, $preAuth);
        $payload['cancel_url'] = $failureUrl;
        $payload['return_url'] = $successUrl;
        $payload['response_method'] = 'POST';
        $payload['payment_completed_by'] = $this->completedByMerchant() ? 'merchant' : 'app';
        $raw = $this->postRaw('/api/paySmart3D', $payload, 'text/html, application/json');
        $trimmed = ltrim($raw);
        if (str_starts_with($trimmed, '<')) {
            if (stripos($trimmed, '<form') === false) {
                throw new PaymentException('Sipay 3D form could not be created.', ['body' => 'html']);
            }

            return $raw;
        }
        $decoded = SipayJson::decode($raw);

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function cardPayload(
        Card $card,
        string $invoiceId,
        int $amount,
        string $currency,
        int $installment,
        ?string $clientIp,
        ?Customer $customer,
        ?string $description,
        bool $preAuth,
    ): array {
        $total = SipayJson::amount($amount);
        $currencyCode = SipayJson::currency($currency);
        $installments = (string) max(1, $installment);
        $name = $this->splitName($customer?->name ?: $card->holderName ?: 'Customer Name');

        return [
            'cc_holder_name' => $card->holderName ?: trim($name[0] . ' ' . $name[1]),
            'cc_no' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'expiry_month' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'expiry_year' => substr($card->expiryYyyyMm(), 0, 4),
            'cvv' => (string) ($card->cvv ?? ''),
            'currency_code' => $currencyCode,
            'installments_number' => $installments,
            'invoice_id' => $invoiceId,
            'invoice_description' => $description ?: $invoiceId,
            'name' => $name[0],
            'surname' => $name[1],
            'total' => $total,
            'merchant_key' => $this->merchantKey,
            'items' => json_encode($this->items($amount, $description ?: $invoiceId, null), JSON_THROW_ON_ERROR),
            'hash_key' => $this->hash->generate([$total, $installments, $currencyCode, $this->merchantKey, $invoiceId], $this->appSecret),
            'bill_address1' => (string) ($this->config['bill_address1'] ?? 'Address'),
            'bill_email' => $customer?->email ?: (string) ($this->config['bill_email'] ?? 'customer@example.com'),
            'bill_phone' => (string) ($this->config['bill_phone'] ?? '5555555555'),
            'ip' => $this->ipv4($clientIp ?: $customer?->ip),
            'transaction_type' => $preAuth ? 'PreAuth' : 'Auth',
            'order_type' => 0,
            'app_lang' => $this->appLang,
        ];
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $responseClass
     * @return T
     */
    private function refundAmount(string $invoiceId, ?int $amount, string $currency, string $responseClass): RefundResponse
    {
        SipayJson::currency($currency);
        $invoiceId = $this->invoiceId($invoiceId, null, RefundException::class);
        if ($amount !== null && $amount <= 0) {
            throw new RefundException('Sipay refund amount must be greater than 0.');
        }
        $amountText = $amount === null ? '0' : SipayJson::amount($amount);
        $raw = $this->refundRequest($invoiceId, $amountText);
        $success = SipayJson::statusCode($raw) === 100;
        $response = new $responseClass(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: SipayJson::stringOrNull($raw['order_no'] ?? null),
            orderId: $invoiceId,
            authCode: null,
            rrn: SipayJson::stringOrNull($raw['ref_no'] ?? $raw['ref_number'] ?? null),
            resultCode: SipayJson::stringOrNull($raw['status_code'] ?? null),
            resultDetail: SipayJson::message($raw),
            raw: SipayJson::sanitize($raw),
        );
        if (!$success) {
            throw new RefundException($response->resultDetail ?: 'Sipay refund failed.', $response->raw);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function refundRequest(string $invoiceId, string $amount): array
    {
        return $this->postJson('/api/refund', [
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'app_id' => $this->appId,
            'app_secret' => $this->appSecret,
            'merchant_key' => $this->merchantKey,
            'hash_key' => $this->hash->generate([$amount, $invoiceId, $this->merchantKey], $this->appSecret),
            'refund_transaction_id' => '',
            'app_lang' => $this->appLang,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function completePayment(string $invoiceId, string $orderId, string $status): array
    {
        return $this->postJson('/payment/complete', [
            'merchant_key' => $this->merchantKey,
            'invoice_id' => $invoiceId,
            'order_id' => $orderId,
            'status' => $status,
            'hash_key' => $this->hash->generate([$this->merchantKey, $invoiceId, $orderId, $status], $this->appSecret),
            'app_lang' => $this->appLang,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function confirmPayment(string $invoiceId, int $status, int $amount): array
    {
        return $this->postJson('/api/confirmPayment', [
            'invoice_id' => $invoiceId,
            'merchant_key' => $this->merchantKey,
            'status' => $status,
            'hash_key' => $this->hash->generate([$this->merchantKey, $invoiceId, (string) $status], $this->appSecret),
            'total' => SipayJson::amount($amount),
            'app_lang' => $this->appLang,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $payload): array
    {
        return SipayJson::decode($this->postRaw($path, $payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postRaw(string $path, array $payload, string $accept = 'application/json'): string
    {
        $url = $this->apiBase . $path;
        $this->assertHttps($url);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => $accept,
        ];
        if ($path !== '/api/token') {
            $headers['Authorization'] = 'Bearer ' . $this->token();
        }

        return $this->http->post($url, json_encode($payload, JSON_THROW_ON_ERROR), $headers);
    }

    private function token(): string
    {
        if ($this->token !== null && $this->tokenExpiresAt > time() + 30) {
            return $this->token;
        }
        $raw = SipayJson::decode($this->http->post($this->apiBase . '/api/token', json_encode([
            'app_id' => $this->appId,
            'app_secret' => $this->appSecret,
            'app_lang' => $this->appLang,
        ], JSON_THROW_ON_ERROR), [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]));
        $token = SipayJson::stringOrNull(SipayJson::data($raw)['token'] ?? null);
        if ($token === null || SipayJson::statusCode($raw) !== 100) {
            throw new GatewayException(SipayJson::message($raw) ?: 'Sipay token could not be generated.', SipayJson::sanitize($raw));
        }
        $this->token = $token;
        $expiresAt = strtotime((string) (SipayJson::data($raw)['expires_at'] ?? ''));
        $this->tokenExpiresAt = $expiresAt !== false ? $expiresAt : time() + 7000;

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function checkStatus(string $invoiceId): array
    {
        return $this->postJson('/api/checkstatus', [
            'merchant_key' => $this->merchantKey,
            'invoice_id' => $invoiceId,
            'include_pending_status' => true,
            'show_refund_info' => 'Y',
            'hash_key' => $this->hash->generate([$invoiceId, $this->merchantKey], $this->appSecret),
            'app_lang' => $this->appLang,
        ]);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function queryAmountMinor(array $query): int
    {
        $price = SipayJson::stringOrNull($query['product_price'] ?? null);
        if ($price !== null && is_numeric($price)) {
            return Currency::toMinor($price);
        }
        $amount = $query['transaction_amount'] ?? 0;
        if (is_numeric($amount)) {
            return Currency::toMinor((string) $amount);
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function isSaleWebhook(array $payload): bool
    {
        $status = strtolower($this->payloadString($payload, 'status'));

        return in_array($status, ['completed', 'failed'], true);
    }

    /**
     * @param list<array<string, mixed>>|null $basketItems
     * @return list<array<string, mixed>>
     */
    private function items(int $amount, string $name, ?array $basketItems): array
    {
        if (is_array($basketItems) && $basketItems !== []) {
            return $basketItems;
        }

        return [[
            'name' => $name,
            'price' => SipayJson::amount($amount),
            'quantity' => 1,
            'description' => $name,
        ]];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $first = $parts[0] ?? 'Customer';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'Name';

        return [$first, $last];
    }

    private function ipv4(?string $ip): string
    {
        $ip = trim((string) $ip);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }

        return (string) ($this->config['client_ip'] ?? '127.0.0.1');
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function invoiceId(?string $primary, ?string $fallback, string $exception): string
    {
        $value = trim((string) ($primary ?: $fallback ?: ''));
        if ($value === '') {
            throw new $exception('Sipay invoice_id is required in order.id or referenceTransactionId.');
        }

        return $value;
    }

    private function successUrl(): string
    {
        $url = trim((string) ($this->config['success_url'] ?? ''));
        if ($url === '') {
            throw new PaymentException('Sipay requires config success_url.');
        }

        return $url;
    }

    private function failureUrl(): string
    {
        $url = trim((string) ($this->config['error_url'] ?? $this->config['failure_url'] ?? $this->successUrl()));

        return $url;
    }

    private function completedByMerchant(): bool
    {
        return strtolower((string) ($this->config['payment_completed_by'] ?? 'app')) === 'merchant';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadString(array $payload, string $key): string
    {
        return (string) ($payload[$key] ?? '');
    }

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            if (isset($this->config[$key]) && trim((string) $this->config[$key]) !== '') {
                return trim((string) $this->config[$key]);
            }
        }

        throw new GatewayException('Sipay config [' . $keys[0] . '] is required.');
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Sipay endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Sipay {$field} must use HTTPS.");
        }
    }
}
