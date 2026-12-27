<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Paycell;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Paycell\Support\PaycellJson;
use OmniPayment\Models\Card;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Hash\PaycellHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class PaycellGateway implements
    PaymentGatewayInterface,
    SupportsThreeD,
    SupportsQuery,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPreAuth,
    SupportsCapture,
    SupportsTokenization
{
    private HttpClient $http;

    private PaycellHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $applicationName;

    private string $applicationPwd;

    private string $secureCode;

    private string $merchantCode;

    private string $msisdn;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->applicationName = $this->required(['application_name', 'username', 'applicationName']);
        $this->applicationPwd = $this->required(['application_pwd', 'password', 'applicationPwd']);
        $this->secureCode = $this->required(['secure_code', 'secret_key', 'secureCode']);
        $this->merchantCode = $this->required(['merchant_code', 'merchant_id', 'merchantCode']);
        $this->msisdn = $this->normalizeMsisdn((string) ($this->config['msisdn'] ?? $this->config['phone'] ?? ''));
        if ($this->msisdn === '') {
            throw new GatewayException('Paycell config [msisdn] is required.');
        }

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new PaycellHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'paycell';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Paycell amount must be greater than 0.');
        }
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->confirmProvisioned($orderId, $request->amount, $request->installment);
        }
        if ($request->card === null) {
            throw new PaymentException('Paycell pay() requires a card.');
        }
        if ($this->allowsNonSecure()) {
            return $this->provision($request->card, $orderId, $request->amount, $request->currency, $request->installment, 'SALE', null, $request->clientIp);
        }

        $form = $this->createThreeDForm(new ThreeDFormRequest(
            amount: $request->amount,
            card: $request->card,
            successUrl: $this->successUrl(),
            failureUrl: $this->failureUrl(),
            currency: $request->currency,
            order: new \OmniPayment\Models\Order($orderId),
            installment: $request->installment,
            clientIp: $request->clientIp,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Paycell 3D form is ready; collection completes after callback verification.',
            raw: [
                'html' => $form->html,
                'fields' => PaycellJson::sanitize($form->fields),
                'threeDSessionId' => $form->verifyEnrollmentRequestId,
                'cardToken' => $form->md,
            ],
            installment: max(1, $request->installment),
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($orderId, $request->amount, $request->installment));
        }
        if ($request->card === null) {
            throw new PaymentException('Paycell preAuth() requires a card.');
        }
        if ($this->allowsNonSecure()) {
            return $this->asPreAuth($this->provision($request->card, $orderId, $request->amount, $request->currency, $request->installment, 'PREAUTH', null, $request->clientIp));
        }

        $form = $this->startThreeD($request->card, $orderId, $request->amount, $request->currency, $request->installment, $this->successUrl(), $request->clientIp, 'PREAUTH');

        return $this->asPreAuth(new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Paycell 3D PreAuth form is ready; authorization completes after callback verification.',
            raw: [
                'html' => $form->html,
                'fields' => PaycellJson::sanitize($form->fields),
                'threeDSessionId' => $form->verifyEnrollmentRequestId,
                'cardToken' => $form->md,
            ],
            installment: max(1, $request->installment),
        ));
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->verifyEnrollmentRequestId, PaymentException::class);
        if ($request->amount <= 0) {
            throw new PaymentException('Paycell amount must be greater than 0.');
        }

        return $this->startThreeD(
            $request->card,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            $request->successUrl,
            $request->clientIp,
            'AUTH',
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payment = $this->completeThreeD(
            $request->payload,
            $request->verifyEnrollmentRequestId,
            $request->amount,
            $request->currency,
            $request->installment ?? 1,
        );

        return new VerifyResponse(
            success: $payment->success,
            status: $payment->success ? ($payment->status === TransactionStatus::Authorized ? 'authorized' : 'paid') : 'failed',
            mdStatus: PaycellJson::pick($payment->raw, 'mdStatus'),
            eci: null,
            cavv: null,
            mpiTransactionId: $request->verifyEnrollmentRequestId,
            raw: $payment->raw,
            amount: $request->amount,
            currency: $request->currency,
            installment: $payment->installment,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $reference = $this->referenceNumber($orderId);
        $raw = $this->apiPost('inquireAll', [
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'originalReferenceNumber' => $reference,
            'referenceNumber' => $this->nextReference('Q'),
            'paymentMethodType' => 'CREDIT_CARD',
        ]);

        $statusName = strtoupper((string) (PaycellJson::pick($raw, 'status') ?? PaycellJson::pick($raw, 'transactionState') ?? ''));
        $provision = $this->latestProvision($raw);
        $amount = isset($provision['amount']) && is_numeric($provision['amount']) ? (int) $provision['amount'] : null;
        $type = strtoupper((string) ($provision['provisionType'] ?? ''));

        $status = match (true) {
            in_array($statusName, ['REVERSE', 'REVERSED', 'CANCEL', 'CANCELLED'], true) || $type === 'REVERSE' => 'cancelled',
            in_array($statusName, ['REFUND', 'REFUNDED'], true) || $type === 'REFUND' => 'refunded',
            PaycellJson::isSuccessful($raw) && in_array($type, ['PREAUTH', 'PRE_AUTH'], true) => 'authorized',
            PaycellJson::isSuccessful($raw) && ($statusName === '' || in_array($statusName, ['SUCCESS', 'APPROVED', 'SALE', 'COMPLETED'], true)) => 'paid',
            PaycellJson::responseCode($raw) !== null && !PaycellJson::isSuccessful($raw) => 'failed',
            default => 'pending',
        };

        $response = new QueryResponse(
            success: $status === 'paid',
            resultCode: PaycellJson::responseCode($raw),
            resultDetail: PaycellJson::responseText($raw),
            transactions: [[
                'orderId' => $orderId,
                'transactionid' => $reference,
                'amount' => $amount,
                'txnType' => $type !== '' ? $type : ($statusName !== '' ? $statusName : null),
                'authCode' => PaycellJson::stringOrNull($provision['approvalCode'] ?? PaycellJson::pick($raw, 'approvalCode')),
                'hostRefNum' => PaycellJson::stringOrNull($raw['orderId'] ?? $reference),
            ]],
            raw: PaycellJson::sanitize($raw),
            pending: $status === 'pending',
            status: $status,
        );

        if (($response->success || $response->status === 'authorized') && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('Paycell query amount does not match.', PaycellJson::sanitize($raw));
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Paycell query failed.', PaycellJson::sanitize($raw));
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $amount = $this->queryAmount($orderId);
        $raw = $this->apiPost('reverse', [
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'originalReferenceNumber' => $this->referenceNumber($orderId),
            'referenceNumber' => $this->nextReference('C'),
            'amount' => (string) $amount,
        ]);
        if (!PaycellJson::isSuccessful($raw)) {
            throw new CancelException(PaycellJson::responseText($raw) ?: 'Paycell cancel failed.', PaycellJson::sanitize($raw));
        }

        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: $this->referenceNumber($orderId),
            orderId: $orderId,
            authCode: PaycellJson::pick($raw, 'approvalCode'),
            rrn: $this->referenceNumber($orderId),
            resultCode: PaycellJson::responseCode($raw),
            resultDetail: PaycellJson::responseText($raw),
            raw: PaycellJson::sanitize($raw),
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);

        return $this->doRefund($orderId, $amount, RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);

        return $this->doRefund($orderId, $request->amount, PartialRefundResponse::class);
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        if ($request->amount <= 0) {
            throw new CaptureException('Paycell capture amount must be greater than 0.');
        }
        $raw = $this->apiPost('provisionAll', [
            'paymentMethodType' => 'CREDIT_CARD',
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'referenceNumber' => $this->nextReference('P'),
            'originalReferenceNumber' => $this->referenceNumber($orderId),
            'amount' => (string) $request->amount,
            'currency' => PaycellJson::currency($request->currency),
            'installmentCount' => 0,
            'paymentType' => 'POSTAUTH',
        ]);
        if (!PaycellJson::isSuccessful($raw)) {
            throw new CaptureException(PaycellJson::responseText($raw) ?: 'Paycell capture failed.', PaycellJson::sanitize($raw));
        }

        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Captured,
            transactionId: $this->referenceNumber($orderId),
            orderId: $orderId,
            authCode: PaycellJson::pick($raw, 'approvalCode'),
            rrn: PaycellJson::pick($raw, 'orderId') ?? $this->referenceNumber($orderId),
            resultCode: PaycellJson::responseCode($raw),
            resultDetail: PaycellJson::responseText($raw),
            raw: PaycellJson::sanitize($raw),
        );
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        return new CustomerResponse(
            success: true,
            customerNumber: $request->customerNumber,
            alreadyExists: true,
            resultCode: '0',
            resultDetail: 'Paycell uses msisdn; customer record is local.',
            raw: ['customerNumber' => $request->customerNumber],
        );
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        return $this->createCustomer($request);
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $token = $this->cardToken($request->card, $request->customerNumber);

        return new TokenizeResponse(
            success: true,
            customerNumber: $request->customerNumber,
            panCode: $token['cardToken'],
            resultCode: $token['code'],
            resultDetail: $token['detail'],
            raw: PaycellJson::sanitize($token['raw']),
        );
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        return $this->tokenize(new TokenizeRequest($request->customerNumber, $request->card));
    }

    private function startThreeD(
        Card $card,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $successUrl,
        ?string $clientIp,
        string $transactionType,
    ): ThreeDFormResponse {
        if ($successUrl === '' || parse_url($successUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('Paycell successUrl must use HTTPS.');
        }
        PaycellJson::currency($currency);
        $token = $this->cardToken($card, $orderId);
        $session = $this->apiPost('getThreeDSession', [
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'amount' => (string) $amount,
            'installmentCount' => max(0, $installment > 1 ? $installment : 0),
            'cardToken' => $token['cardToken'],
            'transactionType' => $transactionType,
            'target' => 'MERCHANT',
        ], $clientIp);
        $sessionId = PaycellJson::pick($session, 'threeDSessionId');
        if (!PaycellJson::isSuccessful($session) || $sessionId === null) {
            throw new PaymentException(PaycellJson::responseText($session) ?: 'Paycell 3D session could not be created.', PaycellJson::sanitize($session));
        }

        $action = (string) ($this->endpoints['three_d'] ?? '');
        $this->assertHttps($action);
        $fields = [
            'threeDSessionId' => $sessionId,
            'callbackurl' => $successUrl,
            'isPost3DResult' => 'true',
        ];

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'pending',
            acsUrl: $action,
            paReq: null,
            md: $token['cardToken'],
            verifyEnrollmentRequestId: $sessionId,
            html: $this->formBuilder->build($action, $fields, 'Paycell'),
            fields: $fields,
            raw: [
                'session' => PaycellJson::sanitize($session),
                'cardToken' => $token['cardToken'],
                'orderId' => $orderId,
                'transactionType' => $transactionType,
            ],
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function completeThreeD(array $payload, string $sessionId, int $amount, string $currency, int $installment): PaymentResponse
    {
        $sessionId = trim($sessionId !== '' ? $sessionId : (string) (PaycellJson::pick($payload, 'threeDSessionId') ?? ''));
        $cardToken = PaycellJson::pick($payload, 'cardToken') ?? PaycellJson::pick($payload, 'md');
        $orderId = PaycellJson::pick($payload, 'orderId') ?? PaycellJson::pick($payload, 'merchantPaymentId') ?? '';
        if ($sessionId === '' || $cardToken === null || $orderId === '' || $amount <= 0) {
            throw new VerificationException('Paycell verify requires threeDSessionId, cardToken, orderId and amount.');
        }

        $result = $this->apiPost('getThreeDSessionResult', [
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'threeDSessionId' => $sessionId,
            'referenceNumber' => $this->referenceNumber($orderId),
        ]);
        $mdStatus = PaycellJson::pick($result, 'mdStatus') ?? '';
        $threeDResult = PaycellJson::pick($result, 'threeDResult') ?? '';
        if (!PaycellJson::isSuccessful($result) || ($mdStatus !== '' && $mdStatus !== '1') || ($threeDResult !== '' && $threeDResult !== '0')) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Failed,
                transactionId: $sessionId,
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: PaycellJson::responseCode($result) ?? $mdStatus,
                resultDetail: PaycellJson::pick($result, 'mdErrorMessage') ?? PaycellJson::responseText($result),
                raw: PaycellJson::sanitize($result) + ['mdStatus' => $mdStatus],
                installment: max(1, $installment),
            );
        }

        $paymentType = strtoupper((string) (PaycellJson::pick($payload, 'transactionType') ?? 'SALE'));
        if ($paymentType === 'AUTH') {
            $paymentType = 'SALE';
        }
        if (!in_array($paymentType, ['SALE', 'PREAUTH'], true)) {
            $paymentType = 'SALE';
        }

        $provision = $this->apiPost('provisionAll', [
            'paymentMethodType' => 'CREDIT_CARD',
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'referenceNumber' => $this->referenceNumber($orderId),
            'amount' => (string) $amount,
            'currency' => PaycellJson::currency($currency),
            'installmentCount' => $installment > 1 ? $installment : 0,
            'paymentType' => $paymentType,
            'threeDSessionId' => $sessionId,
            'cardToken' => $cardToken,
        ]);
        if (!PaycellJson::isSuccessful($provision)) {
            return new PaymentResponse(
                success: false,
                status: TransactionStatus::Failed,
                transactionId: $this->referenceNumber($orderId),
                orderId: $orderId,
                authCode: PaycellJson::pick($provision, 'approvalCode'),
                rrn: PaycellJson::pick($provision, 'orderId'),
                resultCode: PaycellJson::responseCode($provision),
                resultDetail: PaycellJson::responseText($provision),
                raw: PaycellJson::sanitize($provision),
                installment: max(1, $installment),
            );
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        } catch (QueryException $e) {
            throw new VerificationException($e->getMessage() ?: 'Paycell query did not approve the payment.', $e->context(), previous: $e);
        }

        $authorized = $query->status === 'authorized' || $paymentType === 'PREAUTH';

        return new PaymentResponse(
            success: true,
            status: $authorized && !$query->success ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: $this->referenceNumber($orderId),
            orderId: $orderId,
            authCode: PaycellJson::pick($provision, 'approvalCode'),
            rrn: PaycellJson::pick($provision, 'orderId'),
            resultCode: PaycellJson::responseCode($provision),
            resultDetail: PaycellJson::responseText($provision),
            raw: [
                'result' => PaycellJson::sanitize($result),
                'provision' => PaycellJson::sanitize($provision),
                'query' => $query->raw,
                'mdStatus' => $mdStatus,
            ],
            installment: max(1, $installment),
        );
    }

    private function provision(
        Card $card,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $paymentType,
        ?string $threeDSessionId,
        ?string $clientIp,
    ): PaymentResponse {
        if ($amount <= 0) {
            throw new PaymentException('Paycell amount must be greater than 0.');
        }
        $token = $this->cardToken($card, $orderId);
        $raw = $this->apiPost('provisionAll', [
            'paymentMethodType' => 'CREDIT_CARD',
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'referenceNumber' => $this->referenceNumber($orderId),
            'amount' => (string) $amount,
            'currency' => PaycellJson::currency($currency),
            'installmentCount' => $installment > 1 ? $installment : 0,
            'paymentType' => $paymentType,
            'cardToken' => $token['cardToken'],
            'threeDSessionId' => $threeDSessionId,
        ], $clientIp);
        if (!PaycellJson::isSuccessful($raw)) {
            throw new PaymentException(PaycellJson::responseText($raw) ?: 'Paycell payment failed.', PaycellJson::sanitize($raw));
        }

        return new PaymentResponse(
            success: true,
            status: $paymentType === 'PREAUTH' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: $this->referenceNumber($orderId),
            orderId: $orderId,
            authCode: PaycellJson::pick($raw, 'approvalCode'),
            rrn: PaycellJson::pick($raw, 'orderId'),
            resultCode: PaycellJson::responseCode($raw),
            resultDetail: PaycellJson::responseText($raw),
            raw: PaycellJson::sanitize($raw),
            installment: max(1, $installment),
        );
    }

    /**
     * @return array{cardToken: string, code: ?string, detail: ?string, raw: array<string, mixed>}
     */
    private function cardToken(Card $card, string $correlationId): array
    {
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        $cvv = trim((string) ($card->cvv ?? ''));
        if ($pan === '' || $cvv === '') {
            throw new PaymentException('Paycell card number and CVV are required.');
        }

        $header = $this->requestHeader($correlationId, null, true);
        $hashData = $header['hashData'];
        unset($header['hashData']);
        $raw = $this->http->postJson(rtrim((string) ($this->endpoints['token'] ?? ''), '/') . '/getCardTokenSecure', [
            'header' => $header,
            'creditCardNo' => $pan,
            'expireDateMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'expireDateYear' => substr(preg_replace('/\D+/', '', $card->expireYear) ?? '', -2),
            'cvcNo' => $cvv,
            'ccAuthor' => trim((string) ($card->holderName ?? '')),
            'hashData' => $hashData,
        ]);
        $token = PaycellJson::pick($raw, 'cardToken');
        if (!PaycellJson::isSuccessful($raw) || $token === null) {
            throw new PaymentException(PaycellJson::responseText($raw) ?: 'Paycell card token could not be created.', PaycellJson::sanitize($raw));
        }

        return [
            'cardToken' => $token,
            'code' => PaycellJson::responseCode($raw),
            'detail' => PaycellJson::responseText($raw),
            'raw' => $raw,
        ];
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private function doRefund(string $orderId, int $amount, string $class): RefundResponse
    {
        if ($amount <= 0) {
            throw new RefundException('Paycell refund amount must be greater than 0.');
        }

        $raw = $this->apiPost('refundAll', [
            'merchantCode' => $this->merchantCode,
            'msisdn' => $this->msisdn,
            'originalReferenceNumber' => $this->referenceNumber($orderId),
            'referenceNumber' => $this->nextReference('R'),
            'amount' => (string) $amount,
        ]);
        if (!PaycellJson::isSuccessful($raw)) {
            throw new RefundException(PaycellJson::responseText($raw) ?: 'Paycell refund failed.', PaycellJson::sanitize($raw));
        }

        return new $class(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: $this->referenceNumber($orderId),
            orderId: $orderId,
            authCode: PaycellJson::pick($raw, 'approvalCode'),
            rrn: $this->referenceNumber($orderId),
            resultCode: PaycellJson::responseCode($raw),
            resultDetail: PaycellJson::responseText($raw),
            raw: PaycellJson::sanitize($raw),
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function apiPost(string $operation, array $payload, ?string $clientIp = null): array
    {
        $base = rtrim((string) ($this->endpoints['api'] ?? ''), '/');
        $url = $base . '/' . $operation . '/';
        $this->assertHttps($url);
        $payload['requestHeader'] = $this->requestHeader($operation, $clientIp, false);

        return $this->http->postJson($url, $payload);
    }

    /**
     * @return array<string, string>
     */
    private function requestHeader(string $correlationId, ?string $clientIp, bool $withHash): array
    {
        $transactionId = $this->transactionId($correlationId);
        $transactionDateTime = $this->transactionDateTime();
        $header = [
            'applicationName' => $this->applicationName,
            'applicationPwd' => $this->applicationPwd,
            'transactionId' => $transactionId,
            'transactionDateTime' => $transactionDateTime,
            'clientIPAddress' => $this->clientIp($clientIp),
        ];
        if ($withHash) {
            $header['hashData'] = $this->hash->hashData(
                $this->applicationName,
                $this->applicationPwd,
                $transactionId,
                $transactionDateTime,
                $this->secureCode,
            );
        }

        return $header;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function latestProvision(array $raw): array
    {
        $list = $raw['provisionList'] ?? null;
        if (!is_array($list) || $list === []) {
            return [];
        }
        $last = $list[array_key_last($list)] ?? [];

        return is_array($last) ? $last : [];
    }

    private function confirmProvisioned(string $orderId, int $amount, int $installment): PaymentResponse
    {
        $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'Paycell payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: is_string($query->transactions[0]['transactionid'] ?? null) ? $query->transactions[0]['transactionid'] : null,
            orderId: $orderId,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function queryAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = $query->transactions[0]['amount'] ?? null;
        if (!is_int($amount) || $amount <= 0) {
            throw new RefundException('Paycell sale amount could not be read.', $query->raw);
        }

        return $amount;
    }

    private function referenceNumber(string $orderId): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $orderId) ?? '');
        if ($normalized === '') {
            throw new PaymentException('order.id is required for Paycell.');
        }
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($this->config['reference_prefix'] ?? '')) ?? '');
        $value = $prefix . $normalized;
        if (strlen($value) > 20) {
            return substr($value, -20);
        }

        return str_pad($value, 20, '0', STR_PAD_LEFT);
    }

    private function nextReference(string $kind): string
    {
        return str_pad($kind . substr((string) hrtime(true), -19), 20, '0', STR_PAD_LEFT);
    }

    private function transactionId(string $correlationId): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $correlationId) ?? '');
        $stamp = substr($this->transactionDateTime(), -10);

        return str_pad(substr($normalized . $stamp, 0, 20), 20, '0', STR_PAD_LEFT);
    }

    private function transactionDateTime(): string
    {
        $micro = sprintf('%03d', (int) ((microtime(true) - floor(microtime(true))) * 1000));

        return date('YmdHis') . $micro;
    }

    private function normalizeMsisdn(string $msisdn): string
    {
        $digits = preg_replace('/\D+/', '', $msisdn) ?? '';
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }

        return $digits;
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
            throw new PaymentException('Paycell pay() requires config success_url; otherwise use createThreeDForm().');
        }

        return $url;
    }

    private function failureUrl(): string
    {
        $url = trim((string) ($this->config['error_url'] ?? $this->config['success_url'] ?? ''));

        return $url !== '' ? $url : $this->successUrl();
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
    }

    /**
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    private function resolveEndpoints(array $defaults): array
    {
        $endpoints = $defaults;
        $api = trim((string) ($this->config['api_base_url'] ?? ''));
        $token = trim((string) ($this->config['token_base_url'] ?? ''));
        $threeD = trim((string) ($this->config['gateway_3d_url'] ?? ''));
        if ($api !== '') {
            $endpoints['api'] = rtrim($api, '/');
        }
        if ($token !== '') {
            $endpoints['token'] = rtrim($token, '/');
        }
        if ($threeD !== '') {
            $endpoints['three_d'] = $threeD;
        }
        foreach (['api', 'token', 'three_d'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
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

        throw new GatewayException('Paycell config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for Paycell.');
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
            throw new GatewayException('Paycell endpoints must use HTTPS.');
        }
    }
}
