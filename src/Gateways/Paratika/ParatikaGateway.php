<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paratika;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsBinQuery;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Paratika\Support\ParatikaJson;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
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
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Hash\ParatikaHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class ParatikaGateway implements
    PaymentGatewayInterface,
    SupportsThreeD,
    SupportsPaymentForm,
    SupportsQuery,
    SupportsQueryDetailed,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPreAuth,
    SupportsCapture,
    SupportsInstallmentQuery,
    SupportsBinQuery
{
    private HttpClient $http;

    private ParatikaHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchant;

    private string $merchantUser;

    private string $merchantPassword;

    private string $secretKey;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchant = $this->required(['merchant', 'merchant_id', 'merchantId']);
        $this->merchantUser = $this->required(['merchant_user', 'username', 'merchantUser']);
        $this->merchantPassword = $this->required(['merchant_password', 'password', 'merchantPassword']);
        $this->secretKey = trim((string) ($this->config['secret_key'] ?? $this->config['secretKey'] ?? ''));

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new ParatikaHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'paratika';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Paratika amount must be greater than 0.');
        }
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->confirmProvisioned($orderId, $request->amount, $request->installment);
        }

        if ($request->card !== null && $this->allowsNonSecure()) {
            return $this->apiSale('SALE', $request->amount, $request->currency, $orderId, $request->card, $request->installment, $request->clientIp ?: $request->customer?->ip);
        }

        if ($request->card !== null) {
            $form = $this->createThreeDForm(new ThreeDFormRequest(
                amount: $request->amount,
                card: $request->card,
                successUrl: $this->successUrl(),
                failureUrl: $this->failureUrl(),
                currency: $request->currency,
                order: new Order($orderId, $request->order?->description),
                installment: $request->installment,
                clientIp: $request->clientIp ?: $request->customer?->ip,
            ));

            return $this->pendingThreeD($form, $request->installment);
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId, $request->order?->description),
            successUrl: $this->successUrl(),
            errorUrl: $this->failureUrl(),
            currency: $request->currency,
            clientIp: $request->clientIp ?: $request->customer?->ip,
            customerEmail: $request->customer?->email,
            buyer: $request->customer?->name ? ['name' => $request->customer->name] : null,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Paratika 3D Host form is ready; collection completes after callback verification.',
            raw: ['action' => $form->action, 'html' => $form->html, 'fields' => $form->fields, 'sessionToken' => $form->fields['sessionToken'] ?? null],
            installment: max(1, $request->installment),
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Paratika amount must be greater than 0.');
        }
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($orderId, $request->amount, $request->installment));
        }

        if ($request->card !== null && $this->allowsNonSecure()) {
            return $this->asPreAuth($this->apiSale('PREAUTH', $request->amount, $request->currency, $orderId, $request->card, $request->installment, $request->clientIp ?: $request->customer?->ip));
        }

        if ($request->card !== null) {
            $form = $this->cardForm($request->amount, $request->currency, $orderId, $request->installment, $request->card, true, $request->clientIp ?: $request->customer?->ip);

            return $this->asPreAuth(new PaymentResponse(
                success: true,
                status: TransactionStatus::Pending,
                transactionId: null,
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: null,
                resultDetail: 'Paratika 3D PreAuth form is ready; authorization completes after callback verification.',
                raw: ['html' => $form->html, 'fields' => ParatikaJson::sanitize($form->fields), 'sessionToken' => $form->fields['sessionToken'] ?? null],
                installment: max(1, $request->installment),
            ));
        }

        $form = $this->hostedForm($request->amount, $request->currency, $orderId, $request->order?->description, true, $request->clientIp ?: $request->customer?->ip);

        return $this->asPreAuth(new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Paratika 3D Host PreAuth form is ready; authorization completes after callback verification.',
            raw: ['action' => $form->action, 'html' => $form->html, 'fields' => $form->fields],
            installment: max(1, $request->installment),
        ));
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order->id,
            $request->order->description,
            false,
            $request->clientIp,
            $request->successUrl,
            $request->customerEmail,
            is_array($request->buyer) ? (string) ($request->buyer['name'] ?? '') : null,
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->verifyEnrollmentRequestId, PaymentException::class);
        $form = $this->cardForm(
            $request->amount,
            $request->currency,
            $orderId,
            $request->installment,
            $request->card,
            false,
            $request->clientIp,
            $request->successUrl,
        );

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'pending',
            acsUrl: $form->action,
            paReq: null,
            md: $form->fields['sessionToken'] ?? null,
            verifyEnrollmentRequestId: $orderId,
            html: $form->html,
            fields: $form->fields,
            raw: [
                'action' => $form->action,
                'fields' => ParatikaJson::sanitize($form->fields),
                'orderId' => $orderId,
                'sessionToken' => $form->fields['sessionToken'] ?? null,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payment = $this->completeThreeD($request->payload, $request->verifyEnrollmentRequestId, $request->amount, $request->currency, $request->installment ?? 1);

        return new VerifyResponse(
            success: $payment->success,
            status: $payment->success ? ($payment->status === TransactionStatus::Authorized ? 'authorized' : 'paid') : 'failed',
            mdStatus: ParatikaJson::pick($request->payload, 'mdStatus'),
            eci: null,
            cavv: null,
            mpiTransactionId: $payment->transactionId,
            raw: $payment->raw,
            amount: $request->amount,
            currency: $request->currency,
            installment: $payment->installment,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

            return $this->fromQuery($query, $request->orderId, $request->amount);
        }

        return $this->completeThreeD($request->payload, $request->orderId, $request->amount, $request->currency, 1);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = ParatikaJson::stringOrNull($request->orderId);
        $pgTranId = ParatikaJson::stringOrNull($request->transactionId);
        if ($orderId === null && $pgTranId === null) {
            throw new QueryException('Paratika query requires orderId or transactionId.');
        }

        $fields = ['ACTION' => 'QUERYTRANSACTION'];
        if ($orderId !== null) {
            $fields['MERCHANTPAYMENTID'] = $orderId;
        }
        if ($pgTranId !== null) {
            $fields['PGTRANID'] = $pgTranId;
        }

        $raw = $this->post($fields);
        if (!ParatikaJson::approved($raw)) {
            throw new QueryException(ParatikaJson::message($raw) ?: 'Paratika query failed.', ParatikaJson::sanitize($raw));
        }

        $tx = $this->latestTransaction($raw);
        $statusName = strtoupper((string) ($tx['transactionStatus'] ?? ''));
        $type = strtoupper((string) ($tx['transactionType'] ?? ''));
        $amount = ParatikaJson::amountMinor($tx['amount'] ?? null);
        $resolvedOrder = $orderId ?? ParatikaJson::stringOrNull($tx['merchantPaymentId'] ?? $tx['pgOrderId'] ?? null);

        $status = match (true) {
            $statusName === 'VD' || $type === 'VOID' => 'cancelled',
            in_array($type, ['REFUND', 'PTREFUND'], true) && $statusName === 'AP' => 'refunded',
            $statusName === 'AP' && $type === 'PREAUTH' => 'authorized',
            $statusName === 'AP' => 'paid',
            $statusName === 'IP' || $statusName === 'MR' => 'pending',
            default => 'failed',
        };

        $response = new QueryResponse(
            success: $status === 'paid',
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            transactions: [[
                'orderId' => $resolvedOrder,
                'transactionid' => ParatikaJson::stringOrNull($tx['pgTranId'] ?? null),
                'amount' => $amount,
                'txnType' => $type !== '' ? $type : null,
                'authCode' => ParatikaJson::stringOrNull($tx['pgTranApprCode'] ?? null),
                'hostRefNum' => ParatikaJson::stringOrNull($tx['pgTranRefId'] ?? null),
            ]],
            raw: ParatikaJson::sanitize($raw),
            pending: $status === 'pending',
            status: $status,
        );

        if (($response->success || $response->status === 'authorized') && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('Paratika query amount does not match.', ParatikaJson::sanitize($raw));
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Paratika query failed.', ParatikaJson::sanitize($raw));
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $query = $this->query(new QueryRequest(orderId: $request->orderId));
        $tx = $this->latestTransaction($query->raw);
        $amount = ParatikaJson::amountMinor($tx['amount'] ?? null);
        $refunded = $query->status === 'refunded' ? $amount : 0;

        return new QueryDetailedResponse(
            success: $query->success || in_array($query->status, ['authorized', 'cancelled', 'refunded'], true),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            orderId: $request->orderId,
            status: $query->status,
            transactionAmount: $amount,
            refundTransactionAmount: $refunded,
            netTransactionAmount: $amount !== null ? $amount - (int) $refunded : null,
            refunds: [],
            raw: $query->raw,
            pending: $query->pending,
        );
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $fields = ['ACTION' => 'VOID', 'MERCHANTPAYMENTID' => $orderId];
        if ($request->transactionId !== null && $request->transactionId !== '' && $request->transactionId !== $orderId) {
            $fields['PGTRANID'] = $request->transactionId;
        }
        $raw = $this->post($fields);
        if (!ParatikaJson::approved($raw)) {
            throw new CancelException(ParatikaJson::message($raw) ?: 'Paratika cancel failed.', ParatikaJson::sanitize($raw));
        }

        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: ParatikaJson::pick($raw, 'pgTranId') ?? $orderId,
            orderId: ParatikaJson::pick($raw, 'merchantPaymentId') ?? $orderId,
            authCode: ParatikaJson::pick($raw, 'pgTranApprCode'),
            rrn: ParatikaJson::pick($raw, 'pgTranRefId'),
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            raw: ParatikaJson::sanitize($raw),
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);

        return $this->doRefund($orderId, $request->transactionId, $amount, $request->currency, RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);

        return $this->doRefund($orderId, $request->transactionId, $request->amount, $request->currency, PartialRefundResponse::class);
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        if ($request->amount <= 0) {
            throw new CaptureException('Paratika capture amount must be greater than 0.');
        }
        $fields = [
            'ACTION' => 'POSTAUTH',
            'MERCHANTPAYMENTID' => $orderId,
            'AMOUNT' => ParatikaJson::amount($request->amount),
            'CURRENCY' => ParatikaJson::currency($request->currency),
        ];
        if ($request->transactionId !== null && $request->transactionId !== '' && $request->transactionId !== $orderId) {
            $fields['PGTRANID'] = $request->transactionId;
        }
        $raw = $this->post($fields);
        if (!ParatikaJson::approved($raw)) {
            throw new CaptureException(ParatikaJson::message($raw) ?: 'Paratika capture failed.', ParatikaJson::sanitize($raw));
        }

        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Captured,
            transactionId: ParatikaJson::pick($raw, 'pgTranId') ?? $orderId,
            orderId: ParatikaJson::pick($raw, 'merchantPaymentId') ?? $orderId,
            authCode: ParatikaJson::pick($raw, 'pgTranApprCode'),
            rrn: ParatikaJson::pick($raw, 'pgTranRefId'),
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            raw: ParatikaJson::sanitize($raw),
        );
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $bin = substr(preg_replace('/\D+/', '', $request->card->number) ?? '', 0, 8);
        $raw = $this->post([
            'ACTION' => 'QUERYINSTALLMENT',
            'BIN' => $bin,
        ]);
        if (!ParatikaJson::approved($raw)) {
            throw new QueryException(ParatikaJson::message($raw) ?: 'Paratika installment query failed.', ParatikaJson::sanitize($raw));
        }

        $available = $this->installmentAvailable($raw, $request->installment);

        return new InstallmentQueryResponse(
            success: $available,
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: null,
            currency: $request->currency,
            transactionId: $request->transactionId,
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            raw: ParatikaJson::sanitize($raw),
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        $bin = substr(preg_replace('/\D+/', '', $binNumber) ?? '', 0, 8);
        if ($bin === '') {
            throw new QueryException('Paratika BIN is required.');
        }

        $raw = $this->post([
            'ACTION' => 'QUERYBIN',
            'BIN' => $bin,
        ]);
        if (!ParatikaJson::approved($raw)) {
            throw new QueryException(ParatikaJson::message($raw) ?: 'Paratika BIN query failed.', ParatikaJson::sanitize($raw));
        }

        return ParatikaJson::sanitize($raw);
    }

    private function hostedForm(
        int $amount,
        string $currency,
        string $orderId,
        ?string $description,
        bool $preAuth,
        ?string $clientIp,
        ?string $successUrl = null,
        ?string $email = null,
        ?string $name = null,
    ): PaymentFormResponse {
        $token = $this->sessionToken($amount, $currency, $orderId, $description, $preAuth, $clientIp, $successUrl, $email, $name);
        $action = rtrim((string) ($this->endpoints['hpp'] ?? ''), '/') . '/' . $token;

        return new PaymentFormResponse(
            action: $action,
            html: $this->formBuilder->build($action, ['sessionToken' => $token], 'Paratika'),
            fields: ['sessionToken' => $token],
            orderId: $orderId,
            amount: $amount,
        );
    }

    private function cardForm(
        int $amount,
        string $currency,
        string $orderId,
        int $installment,
        Card $card,
        bool $preAuth,
        ?string $clientIp,
        ?string $successUrl = null,
    ): PaymentFormResponse {
        $token = $this->sessionToken($amount, $currency, $orderId, null, $preAuth, $clientIp, $successUrl, null, $card->holderName);
        $model = $this->paymentModel();
        $base = $model === '3dpay' ? (string) ($this->endpoints['sale3d'] ?? '') : (string) ($this->endpoints['auth3d'] ?? '');
        $action = rtrim($base, '/') . '/' . $token;
        $fields = [
            'cardOwner' => trim((string) ($card->holderName ?? '')),
            'pan' => preg_replace('/\D+/', '', $card->number) ?? '',
            'expiryMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'expiryYear' => strlen(preg_replace('/\D+/', '', $card->expireYear) ?? '') === 2 ? '20' . $card->expireYear : (string) $card->expireYear,
            'cvv' => trim((string) ($card->cvv ?? '')),
            'installmentCount' => (string) max(1, $installment),
            'sessionToken' => $token,
        ];
        if ($fields['pan'] === '' || $fields['cvv'] === '') {
            throw new PaymentException('Paratika card number and CVV are required.');
        }

        return new PaymentFormResponse(
            action: $action,
            html: $this->formBuilder->build($action, $fields, 'Paratika'),
            fields: $fields,
            orderId: $orderId,
            amount: $amount,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function completeThreeD(array $payload, string $orderId, int $amount, string $currency, int $installment): PaymentResponse
    {
        $orderId = trim($orderId);
        if ($orderId === '' || $amount <= 0) {
            throw new VerificationException('orderId and amount are required for Paratika 3D verification.');
        }

        $this->assertCallbackHash($payload);

        $responseCode = ParatikaJson::pick($payload, 'responseCode') ?? '';
        $auth3DToken = ParatikaJson::pick($payload, 'auth3DToken');
        $mdStatus = ParatikaJson::pick($payload, 'mdStatus');
        if ($auth3DToken !== null) {
            if ($responseCode !== '' && $responseCode !== '00') {
                return $this->failedPayment($orderId, $payload, $installment);
            }
            if ($mdStatus !== null && $mdStatus !== '1') {
                return $this->failedPayment($orderId, $payload, $installment);
            }
            $sessionToken = ParatikaJson::pick($payload, 'sessionToken') ?? '';
            $action = strtoupper((string) (ParatikaJson::pick($payload, 'transactionType') ?? 'SALE'));
            if (!in_array($action, ['SALE', 'PREAUTH'], true)) {
                $action = 'SALE';
            }
            $raw = $this->post([
                'ACTION' => $action,
                'SESSIONTOKEN' => $sessionToken,
                'AUTH3DTOKEN' => $auth3DToken,
                'MERCHANTPAYMENTID' => $orderId,
                'AMOUNT' => ParatikaJson::amount($amount),
                'CURRENCY' => ParatikaJson::currency($currency),
                'INSTALLMENTS' => (string) max(1, $installment),
            ]);
            if (!ParatikaJson::approved($raw)) {
                return $this->failedPayment($orderId, $raw, $installment);
            }
        } elseif ($responseCode !== '' && $responseCode !== '00') {
            return $this->failedPayment($orderId, $payload, $installment);
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        } catch (QueryException $e) {
            throw new VerificationException($e->getMessage() ?: 'Paratika query did not approve the payment.', $e->context(), previous: $e);
        }

        return $this->fromQuery($query, $orderId, $amount, $installment);
    }

    private function apiSale(string $action, int $amount, string $currency, string $orderId, Card $card, int $installment, ?string $clientIp): PaymentResponse
    {
        if ($amount <= 0) {
            throw new PaymentException('Paratika amount must be greater than 0.');
        }
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        $cvv = trim((string) ($card->cvv ?? ''));
        if ($pan === '' || $cvv === '') {
            throw new PaymentException('Paratika card number and CVV are required.');
        }

        $year = preg_replace('/\D+/', '', $card->expireYear) ?? '';
        $year = strlen($year) === 2 ? '20' . $year : $year;
        $raw = $this->post([
            'ACTION' => $action,
            'MERCHANTPAYMENTID' => $orderId,
            'CUSTOMER' => $this->customerId($orderId),
            'AMOUNT' => ParatikaJson::amount($amount),
            'CURRENCY' => ParatikaJson::currency($currency),
            'CARDPAN' => $pan,
            'CARDEXPIRY' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT) . '.' . $year,
            'CARDCVV' => $cvv,
            'NAMEONCARD' => trim((string) ($card->holderName ?? '')),
            'INSTALLMENTS' => (string) max(1, $installment),
            'CUSTOMERIP' => $this->clientIp($clientIp),
        ]);
        if (!ParatikaJson::approved($raw)) {
            throw new PaymentException(ParatikaJson::message($raw) ?: 'Paratika payment failed.', ParatikaJson::sanitize($raw));
        }

        return new PaymentResponse(
            success: true,
            status: $action === 'PREAUTH' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: ParatikaJson::pick($raw, 'pgTranId'),
            orderId: $orderId,
            authCode: ParatikaJson::pick($raw, 'pgTranApprCode'),
            rrn: ParatikaJson::pick($raw, 'pgTranRefId'),
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            raw: ParatikaJson::sanitize($raw),
            installment: max(1, $installment),
        );
    }

    private function sessionToken(
        int $amount,
        string $currency,
        string $orderId,
        ?string $description,
        bool $preAuth,
        ?string $clientIp,
        ?string $successUrl,
        ?string $email,
        ?string $name,
    ): string {
        if ($amount <= 0) {
            throw new PaymentException('Paratika amount must be greater than 0.');
        }
        $returnUrl = trim((string) ($successUrl ?: $this->config['success_url'] ?? ''));
        if ($returnUrl === '' || parse_url($returnUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('Paratika RETURNURL must use HTTPS.');
        }

        $fields = [
            'ACTION' => 'SESSIONTOKEN',
            'SESSIONTYPE' => 'PAYMENTSESSION',
            'MERCHANTPAYMENTID' => $orderId,
            'AMOUNT' => ParatikaJson::amount($amount),
            'CURRENCY' => ParatikaJson::currency($currency),
            'RETURNURL' => $returnUrl,
            'CUSTOMER' => $this->customerId($orderId),
            'CUSTOMERNAME' => trim((string) ($name ?: 'Musteri')),
            'CUSTOMEREMAIL' => trim((string) ($email ?: ($this->config['customer_email'] ?? 'musteri@example.com'))),
            'CUSTOMERIP' => $this->clientIp($clientIp),
            'ORDERITEMS' => json_encode([[
                'productCode' => $orderId,
                'name' => trim((string) ($description ?: 'Odeme')),
                'quantity' => 1,
                'amount' => (float) ParatikaJson::amount($amount),
            ]], JSON_THROW_ON_ERROR),
        ];
        if ($preAuth) {
            $fields['EXTRA'] = json_encode(['PREAUTH' => 'YES'], JSON_THROW_ON_ERROR);
        }

        $raw = $this->post($fields);
        $token = ParatikaJson::pick($raw, 'sessionToken');
        if (!ParatikaJson::approved($raw) || $token === null) {
            throw new PaymentException(ParatikaJson::message($raw) ?: 'Paratika session token could not be created.', ParatikaJson::sanitize($raw));
        }

        return $token;
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private function doRefund(string $orderId, ?string $transactionId, int $amount, string $currency, string $class): RefundResponse
    {
        if ($amount <= 0) {
            throw new RefundException('Paratika refund amount must be greater than 0.');
        }

        $fields = [
            'ACTION' => 'REFUND',
            'MERCHANTPAYMENTID' => $orderId,
            'AMOUNT' => ParatikaJson::amount($amount),
            'CURRENCY' => ParatikaJson::currency($currency),
        ];
        if ($transactionId !== null && $transactionId !== '' && $transactionId !== $orderId) {
            $fields['PGTRANID'] = $transactionId;
        }
        $raw = $this->post($fields);
        if (!ParatikaJson::approved($raw)) {
            throw new RefundException(ParatikaJson::message($raw) ?: 'Paratika refund failed.', ParatikaJson::sanitize($raw));
        }

        return new $class(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: ParatikaJson::pick($raw, 'pgTranId') ?? $orderId,
            orderId: ParatikaJson::pick($raw, 'merchantPaymentId') ?? $orderId,
            authCode: ParatikaJson::pick($raw, 'pgTranApprCode'),
            rrn: ParatikaJson::pick($raw, 'pgTranRefId'),
            resultCode: ParatikaJson::pick($raw, 'responseCode'),
            resultDetail: ParatikaJson::message($raw),
            raw: ParatikaJson::sanitize($raw),
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function post(array $fields): array
    {
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);
        $payload = $fields + [
            'MERCHANT' => $this->merchant,
            'MERCHANTUSER' => $this->merchantUser,
            'MERCHANTPASSWORD' => $this->merchantPassword,
        ];
        $raw = $this->http->post($url, http_build_query($payload), [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ]);

        return ParatikaJson::decode($raw);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assertCallbackHash(array $payload): void
    {
        $given = ParatikaJson::pick($payload, 'sdSha512') ?? ParatikaJson::pick($payload, 'SD_SHA512');
        if ($this->secretKey === '') {
            return;
        }
        if ($given === null) {
            throw new VerificationException('Paratika callback is missing sdSha512.', ParatikaJson::sanitize($payload));
        }

        $expected = $this->hash->callback(
            (string) (ParatikaJson::pick($payload, 'merchantPaymentId') ?? ''),
            (string) (ParatikaJson::pick($payload, 'customerId') ?? ''),
            (string) (ParatikaJson::pick($payload, 'sessionToken') ?? ''),
            (string) (ParatikaJson::pick($payload, 'responseCode') ?? ''),
            (string) (ParatikaJson::pick($payload, 'random') ?? ''),
            $this->secretKey,
        );
        if (!$this->hash->verify($given, $expected)) {
            throw new VerificationException('Paratika callback hash verification failed.', ParatikaJson::sanitize($payload));
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function latestTransaction(array $raw): array
    {
        $list = $raw['transactionList'] ?? null;
        if (!is_array($list) || $list === []) {
            return [];
        }
        $last = $list[array_key_last($list)] ?? [];

        return is_array($last) ? $last : [];
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function installmentAvailable(array $raw, int $installment): bool
    {
        if ($installment <= 1) {
            return true;
        }
        $systems = $raw['paymentSystemList'] ?? [];
        if (!is_array($systems)) {
            return false;
        }
        foreach ($systems as $system) {
            if (!is_array($system)) {
                continue;
            }
            foreach ($system['installmentList'] ?? [] as $item) {
                if (is_array($item) && (string) ($item['count'] ?? '') === (string) $installment) {
                    return true;
                }
            }
        }

        return false;
    }

    private function confirmProvisioned(string $orderId, int $amount, int $installment): PaymentResponse
    {
        $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'Paratika payment was not confirmed.', $query->raw);
        }

        return $this->fromQuery($query, $orderId, $amount, $installment);
    }

    private function fromQuery(QueryResponse $query, string $orderId, int $amount, int $installment = 1): PaymentResponse
    {
        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException($query->resultDetail ?: 'Paratika query did not approve the payment.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: is_string($query->transactions[0]['transactionid'] ?? null) ? $query->transactions[0]['transactionid'] : null,
            orderId: $orderId,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: ['query' => $query->raw, 'amount' => $amount],
            installment: max(1, $installment),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function failedPayment(string $orderId, array $raw, int $installment): PaymentResponse
    {
        return new PaymentResponse(
            success: false,
            status: TransactionStatus::Failed,
            transactionId: ParatikaJson::pick($raw, 'pgTranId'),
            orderId: $orderId,
            authCode: ParatikaJson::pick($raw, 'pgTranApprCode'),
            rrn: ParatikaJson::pick($raw, 'pgTranRefId'),
            resultCode: ParatikaJson::pick($raw, 'responseCode') ?? ParatikaJson::pick($raw, 'mdStatus'),
            resultDetail: ParatikaJson::message($raw) ?? ParatikaJson::pick($raw, 'mdErrorMsg'),
            raw: ParatikaJson::sanitize($raw),
            installment: max(1, $installment),
        );
    }

    private function pendingThreeD(ThreeDFormResponse $form, int $installment, bool $preAuth = false): PaymentResponse
    {
        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->verifyEnrollmentRequestId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: $preAuth
                ? 'Paratika 3D PreAuth form is ready; authorization completes after callback verification.'
                : 'Paratika 3D form is ready; collection completes after callback verification.',
            raw: ['html' => $form->html, 'fields' => ParatikaJson::sanitize($form->fields), 'sessionToken' => $form->md],
            installment: max(1, $installment),
        );
    }

    /**
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    private function resolveEndpoints(array $defaults): array
    {
        $endpoints = $defaults;
        $api = trim((string) ($this->config['api_base_url'] ?? ''));
        if ($api !== '') {
            $endpoints['api'] = rtrim($api, '/');
        }
        foreach (['api', 'hpp', 'sale3d', 'auth3d'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function paymentModel(): string
    {
        $model = strtolower(trim((string) ($this->config['payment_model'] ?? $this->config['secure_type'] ?? '3d')));

        return in_array($model, ['3dpay', '3d_pay'], true) ? '3dpay' : '3d';
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
    }

    private function customerId(string $orderId): string
    {
        $customer = trim((string) ($this->config['customer'] ?? $this->config['customer_id'] ?? ''));

        return $customer !== '' ? $customer : $orderId;
    }

    private function clientIp(?string $clientIp): string
    {
        $ip = trim((string) ($clientIp ?: ($this->config['client_ip'] ?? '')));

        return $ip !== '' ? $ip : '127.0.0.1';
    }

    private function successUrl(): string
    {
        $url = trim((string) ($this->config['success_url'] ?? ''));
        if ($url === '') {
            throw new PaymentException('Paratika pay() requires config success_url; otherwise use createPaymentForm() or createThreeDForm().');
        }

        return $url;
    }

    private function failureUrl(): string
    {
        $url = trim((string) ($this->config['error_url'] ?? $this->config['success_url'] ?? ''));

        return $url !== '' ? $url : $this->successUrl();
    }

    private function queryAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = $query->transactions[0]['amount'] ?? null;
        if (!is_int($amount) || $amount <= 0) {
            throw new RefundException('Paratika sale amount could not be read for refund.', $query->raw);
        }

        return $amount;
    }

    /**
     * @param list<string> $keys
     */
    private function required(array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('Paratika config [' . $keys[0] . '] is required.');
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function orderId(?string $orderId, ?string $fallback, string $exception): string
    {
        $resolved = trim((string) ($orderId ?? ''));
        if ($resolved !== '') {
            return $resolved;
        }
        $fallback = trim((string) $fallback);
        if ($fallback === '') {
            throw new $exception('orderId is required for Paratika.');
        }

        return $fallback;
    }

    private function asPreAuth(PaymentResponse $pending): PreAuthResponse
    {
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

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Paratika endpoints must use HTTPS.');
        }
    }
}
