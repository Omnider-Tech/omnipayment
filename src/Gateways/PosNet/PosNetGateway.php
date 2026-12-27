<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNet;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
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
use OmniPayment\Gateways\PosNet\Support\PosNetOrderId;
use OmniPayment\Gateways\PosNet\Support\PosNetXml;
use OmniPayment\Models\Card;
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
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Hash\PosNetHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class PosNetGateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture
{
    private HttpClient $http;

    private PosNetHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $terminalId;

    private string $posnetId;

    private string $encKey;

    private string $lang;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        protected readonly array $config,
        array $options = [],
        private readonly string $bank = 'yapikredi',
        private readonly string $gatewayName = 'yapikredi',
    ) {
        $this->merchantId = $this->required(['merchant_id', 'merchantId', 'mid']);
        $this->terminalId = $this->required(['terminal_id', 'terminalId', 'tid']);
        $this->posnetId = $this->required(['posnet_id', 'posnetId']);
        $this->encKey = $this->required(['enc_key', 'encKey', 'secret_key', 'store_key']);
        $this->lang = strtolower(trim((string) ($this->config['lang'] ?? 'tr'))) ?: 'tr';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $bankCatalog = $catalog['banks'][$this->bank][$mode] ?? [];

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($bankCatalog);
        $this->hash = new PosNetHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return $this->gatewayName;
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->confirmProvisioned($request->order?->id, $request->amount, $request->installment);
        }

        if ($request->card !== null && $this->allowsNonSecure()) {
            return $this->apiSale('sale', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment);
        }

        $form = $request->card !== null
            ? $this->cardForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Sale', $request->card)
            : $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Sale');

        return $this->pendingForm($form, $request->installment, 'PosNet 3D form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($request->order?->id, $request->amount, $request->installment));
        }

        if ($request->card !== null && $this->allowsNonSecure()) {
            return $this->asPreAuth($this->apiSale('auth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment));
        }

        $form = $request->card !== null
            ? $this->cardForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth', $request->card)
            : $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth');

        return $this->asPreAuth($this->pendingForm($form, $request->installment, 'PosNet 3D PreAuth form is ready; authorization completes after callback verification.'));
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->buildForm($request, (int) ($this->config['installment'] ?? 1), 'Sale', null);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PosNet 3D form.');
        }

        $form = $this->buildForm(
            new PaymentFormRequest(
                amount: $request->amount,
                order: new Order($orderId),
                successUrl: $request->successUrl,
                errorUrl: $request->failureUrl,
                currency: $request->currency,
            ),
            $request->installment,
            'Sale',
            $request->card,
        );

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'pending',
            acsUrl: $form->action,
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $orderId,
            html: $form->html,
            fields: $form->fields,
            raw: [
                'action' => $form->action,
                'fields' => PosNetXml::sanitize($form->fields),
                'orderId' => $orderId,
            ],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payment = $this->completeThreeD($request->payload, $request->verifyEnrollmentRequestId, $request->amount, $request->currency, $request->installment ?? 1);

        return new VerifyResponse(
            success: $payment->success,
            status: $payment->success ? ($payment->status === TransactionStatus::Authorized ? 'authorized' : 'paid') : 'failed',
            mdStatus: is_string($payment->raw['mdStatus'] ?? null) ? $payment->raw['mdStatus'] : null,
            eci: null,
            cavv: null,
            mpiTransactionId: $request->verifyEnrollmentRequestId,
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
        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'agreement' => [
                'orderID' => PosNetOrderId::followUp($orderId, $this->isThreeDModel()),
            ],
        ], $orderId);

        $transaction = $this->agreementTransaction($raw);
        $approved = PosNetXml::isApproved($raw);
        $state = strtoupper((string) ($transaction['state'] ?? ''));
        $txnStatus = (string) ($transaction['txnStatus'] ?? $transaction['txStatus'] ?? $transaction['txstatus'] ?? '');
        $amount = isset($transaction['amount']) ? (int) $transaction['amount'] : null;

        $status = match (true) {
            str_contains($state, 'REVERSE') => 'cancelled',
            $state === 'RETURN' => 'refunded',
            $approved && $txnStatus === '1' && $state === 'AUTH' => 'authorized',
            $approved && ($txnStatus === '1' || $state === 'SALE' || $state === 'CAPT' || $state === 'CAPTURE') => 'paid',
            !$approved => 'failed',
            default => 'pending',
        };

        $response = new QueryResponse(
            success: $status === 'paid',
            resultCode: PosNetXml::pick($raw, 'approved'),
            resultDetail: PosNetXml::pick($raw, 'respText'),
            transactions: [[
                'orderId' => $orderId,
                'transactionid' => PosNetXml::stringOrNull($transaction['hostLogKey'] ?? $transaction['hostlogkey'] ?? null),
                'amount' => $amount,
                'txnType' => $state !== '' ? $state : null,
                'authCode' => PosNetXml::stringOrNull($transaction['authCode'] ?? null),
                'hostRefNum' => PosNetXml::stringOrNull($transaction['hostLogKey'] ?? $transaction['hostlogkey'] ?? null),
            ]],
            raw: $raw,
            pending: $status === 'pending',
            status: $status,
        );

        if (($response->success || $response->status === 'authorized') && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('PosNet query amount does not match.', $raw);
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'PosNet query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $hostLogKey = $this->hostLogKey($request->transactionId, $orderId, CancelException::class);
        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'tranDateRequired' => '1',
            'reverse' => [
                'transaction' => 'sale',
                'hostLogKey' => $hostLogKey,
            ],
        ], $orderId);

        if (!PosNetXml::isApproved($raw)) {
            throw new CancelException(PosNetXml::pick($raw, 'respText') ?: 'PosNet cancel failed.', $raw);
        }

        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            orderId: $orderId,
            authCode: PosNetXml::pick($raw, 'authCode'),
            rrn: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            resultCode: PosNetXml::pick($raw, 'approved'),
            resultDetail: PosNetXml::pick($raw, 'respText'),
            raw: $raw,
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $this->assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $amount = $request->amount ?? $this->queryAmount($orderId);

        return $this->doRefund($orderId, $request->transactionId, $amount, $request->currency, RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $this->assertCurrency($request->currency);
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);

        return $this->doRefund($orderId, $request->transactionId, $request->amount, $request->currency, PartialRefundResponse::class);
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $this->assertCurrency($request->currency);
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $hostLogKey = $this->hostLogKey($request->transactionId, $orderId, CaptureException::class);
        if ($request->amount < 0) {
            throw new CaptureException('PosNet capture amount must be greater than 0.');
        }
        $amount = $request->amount > 0 ? $request->amount : $this->queryAmount($orderId);
        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'tranDateRequired' => '1',
            'capt' => [
                'hostLogKey' => $hostLogKey,
                'amount' => (string) $amount,
                'currencyCode' => $this->currencyCode($request->currency),
                'installment' => '00',
            ],
        ], $orderId);

        if (!PosNetXml::isApproved($raw)) {
            throw new CaptureException(PosNetXml::pick($raw, 'respText') ?: 'PosNet capture failed.', $raw);
        }

        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Captured,
            transactionId: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            orderId: $orderId,
            authCode: PosNetXml::pick($raw, 'authCode'),
            rrn: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            resultCode: PosNetXml::pick($raw, 'approved'),
            resultDetail: PosNetXml::pick($raw, 'respText'),
            raw: $raw,
        );
    }

    private function hostedForm(int $amount, string $currency, ?string $orderId, int $installment, string $tranType): PaymentFormResponse
    {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? $successUrl));
        if ($successUrl === '') {
            throw new PaymentException('PosNet pay() requires config success_url; otherwise use createPaymentForm().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order(trim((string) $orderId)),
            successUrl: $successUrl,
            errorUrl: $errorUrl !== '' ? $errorUrl : $successUrl,
            currency: $currency,
        ), $installment, $tranType, null);
    }

    private function cardForm(int $amount, string $currency, ?string $orderId, int $installment, string $tranType, Card $card): PaymentFormResponse
    {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? $successUrl));
        if ($successUrl === '') {
            throw new PaymentException('PosNet pay() requires config success_url; otherwise use createThreeDForm().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order(trim((string) $orderId)),
            successUrl: $successUrl,
            errorUrl: $errorUrl !== '' ? $errorUrl : $successUrl,
            currency: $currency,
        ), $installment, $tranType, $card);
    }

    private function buildForm(PaymentFormRequest $request, int $installment, string $tranType, ?Card $card): PaymentFormResponse
    {
        if ($request->amount <= 0) {
            throw new PaymentException('PosNet amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        $xid = PosNetOrderId::payment($orderId);
        $successUrl = trim($request->successUrl);
        if ($successUrl === '' || parse_url($successUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('PosNet successUrl must use HTTPS.');
        }

        $oos = [
            'posnetid' => $this->posnetId,
            'XID' => $xid,
            'amount' => (string) $request->amount,
            'currencyCode' => $this->currencyCode($request->currency),
            'installment' => $this->installment($installment),
            'tranType' => $tranType,
        ];
        if ($card !== null) {
            $oos += $this->cardFields($card);
        }

        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'oosRequestData' => $oos,
        ], $orderId);

        $response = $raw['oosRequestDataResponse'] ?? null;
        if (!PosNetXml::isApproved($raw) || !is_array($response)) {
            throw new PaymentException(PosNetXml::pick($raw, 'respText') ?: 'PosNet 3D encryption failed.', $raw);
        }

        $fields = [
            'mid' => $this->merchantId,
            'posnetID' => $this->posnetId,
            'posnetData' => (string) ($response['data1'] ?? ''),
            'posnetData2' => (string) ($response['data2'] ?? ''),
            'digest' => (string) ($response['sign'] ?? ''),
            'merchantReturnURL' => $successUrl,
            'lang' => $this->lang,
            'url' => '',
            'openANewWindow' => '0',
        ];

        $action = (string) ($this->endpoints['gateway_3d'] ?? '');
        $this->assertHttps($action);

        return new PaymentFormResponse(
            action: $action,
            html: $this->formBuilder->build($action, $fields, 'PosNet'),
            fields: $fields,
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function completeThreeD(array $payload, string $orderId, int $amount, string $currency, int $installment): PaymentResponse
    {
        $orderId = trim($orderId);
        if ($orderId === '') {
            throw new VerificationException('orderId is required for PosNet 3D verification.');
        }
        if ($amount <= 0) {
            throw new VerificationException('amount is required for PosNet 3D verification.');
        }

        $merchantPacket = PosNetXml::pick($payload, 'MerchantPacket') ?? '';
        $bankPacket = PosNetXml::pick($payload, 'BankPacket') ?? '';
        $sign = PosNetXml::pick($payload, 'Sign') ?? '';
        if ($merchantPacket === '' || $bankPacket === '' || $sign === '') {
            throw new VerificationException('PosNet callback is missing MerchantPacket, BankPacket or Sign.', PosNetXml::sanitize($payload));
        }

        $xid = PosNetOrderId::payment($orderId);
        $currencyCode = $this->currencyCode($currency);
        $mac = $this->hash->mac($xid, (string) $amount, $currencyCode, $this->merchantId, $this->encKey, $this->terminalId);

        $resolved = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'oosResolveMerchantData' => [
                'bankData' => $bankPacket,
                'merchantData' => $merchantPacket,
                'sign' => $sign,
                'mac' => $mac,
            ],
        ], $orderId);

        $resolve = $resolved['oosResolveMerchantDataResponse'] ?? null;
        if (!PosNetXml::isApproved($resolved) || !is_array($resolve)) {
            return $this->failedPayment($orderId, $resolved, $installment);
        }

        $mdStatus = (string) ($resolve['mdStatus'] ?? '');
        $resolvedXid = (string) ($resolve['xid'] ?? '');
        $resolvedAmount = (int) ($resolve['amount'] ?? 0);
        $resolvedCurrency = (string) ($resolve['currency'] ?? '');
        $responseMac = $this->hash->responseMac($mdStatus, $resolvedXid, (string) $resolvedAmount, $resolvedCurrency, $this->merchantId, $this->encKey, $this->terminalId);
        if (!$this->hash->verify((string) ($resolve['mac'] ?? ''), $responseMac)) {
            throw new VerificationException('PosNet resolve MAC verification failed.', $resolved);
        }
        if ($resolvedXid !== $xid || $resolvedAmount !== $amount) {
            throw new VerificationException('PosNet callback order or amount does not match.', $resolved);
        }
        if ($mdStatus !== '1') {
            return $this->failedPayment($orderId, $resolved + ['mdStatus' => $mdStatus], $installment);
        }

        $provision = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'oosTranData' => [
                'bankData' => $bankPacket,
                'wpAmount' => '0',
                'mac' => $mac,
            ],
        ], $orderId);

        if (!PosNetXml::isApproved($provision)) {
            return $this->failedPayment($orderId, $provision + ['mdStatus' => $mdStatus], $installment);
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        } catch (QueryException $e) {
            throw new VerificationException($e->getMessage() ?: 'PosNet query did not approve the payment.', $e->context(), previous: $e);
        }

        $authorized = $query->status === 'authorized';

        return new PaymentResponse(
            success: $query->success || $authorized,
            status: $authorized ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: PosNetXml::pick($provision, 'hostlogkey') ?? ($query->transactions[0]['transactionid'] ?? null),
            orderId: $orderId,
            authCode: PosNetXml::pick($provision, 'authCode'),
            rrn: PosNetXml::pick($provision, 'hostlogkey'),
            resultCode: PosNetXml::pick($provision, 'approved'),
            resultDetail: PosNetXml::pick($provision, 'respText'),
            raw: [
                'resolve' => $resolved,
                'provision' => $provision,
                'query' => $query->raw,
                'mdStatus' => $mdStatus,
            ],
            installment: max(1, $installment),
        );
    }

    private function apiSale(string $type, int $amount, string $currency, ?string $orderId, Card $card, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for PosNet pay().');
        }

        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'tranDateRequired' => '1',
            $type => [
                'orderID' => PosNetOrderId::payment($resolved),
                'installment' => $this->installment($installment),
                'amount' => (string) $amount,
                'currencyCode' => $this->currencyCode($currency),
            ] + $this->cardFields($card, false),
        ], $resolved);

        if (!PosNetXml::isApproved($raw)) {
            throw new PaymentException(PosNetXml::pick($raw, 'respText') ?: 'PosNet payment failed.', PosNetXml::sanitize($raw));
        }

        return new PaymentResponse(
            success: true,
            status: $type === 'auth' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: PosNetXml::pick($raw, 'hostlogkey'),
            orderId: $resolved,
            authCode: PosNetXml::pick($raw, 'authCode'),
            rrn: PosNetXml::pick($raw, 'hostlogkey'),
            resultCode: PosNetXml::pick($raw, 'approved'),
            resultDetail: PosNetXml::pick($raw, 'respText'),
            raw: PosNetXml::sanitize($raw),
            installment: max(1, $installment),
        );
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private function doRefund(string $orderId, ?string $transactionId, int $amount, string $currency, string $class): RefundResponse
    {
        if ($amount <= 0) {
            throw new RefundException('PosNet refund amount must be greater than 0.');
        }

        $hostLogKey = $this->hostLogKey($transactionId, $orderId, RefundException::class);
        $raw = $this->postXml([
            'mid' => $this->merchantId,
            'tid' => $this->terminalId,
            'tranDateRequired' => '1',
            'return' => [
                'amount' => (string) $amount,
                'currencyCode' => $this->currencyCode($currency),
                'hostLogKey' => $hostLogKey,
            ],
        ], $orderId);

        if (!PosNetXml::isApproved($raw)) {
            throw new RefundException(PosNetXml::pick($raw, 'respText') ?: 'PosNet refund failed.', $raw);
        }

        return new $class(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            orderId: $orderId,
            authCode: PosNetXml::pick($raw, 'authCode'),
            rrn: PosNetXml::pick($raw, 'hostlogkey') ?? $hostLogKey,
            resultCode: PosNetXml::pick($raw, 'approved'),
            resultDetail: PosNetXml::pick($raw, 'respText'),
            raw: $raw,
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function hostLogKey(?string $transactionId, string $orderId, string $exception): string
    {
        $given = trim((string) $transactionId);
        if ($given !== '' && $given !== $orderId) {
            return $given;
        }

        $query = $this->query(new QueryRequest(orderId: $orderId));
        $host = $query->transactions[0]['hostRefNum'] ?? $query->transactions[0]['transactionid'] ?? null;
        if (!is_string($host) || trim($host) === '') {
            throw new $exception('PosNet hostLogKey could not be read from query.', $query->raw);
        }

        return trim($host);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function agreementTransaction(array $raw): array
    {
        $transactions = $raw['transactions']['transaction'] ?? null;
        if (!is_array($transactions)) {
            return [];
        }
        if (array_is_list($transactions)) {
            $last = $transactions[array_key_last($transactions)] ?? [];

            return is_array($last) ? $last : [];
        }

        return $transactions;
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'PosNet payment was not confirmed.', $query->raw);
        }

        return new PaymentResponse(
            success: true,
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: is_string($query->transactions[0]['transactionid'] ?? null) ? $query->transactions[0]['transactionid'] : null,
            orderId: $resolved,
            authCode: is_string($query->transactions[0]['authCode'] ?? null) ? $query->transactions[0]['authCode'] : null,
            rrn: is_string($query->transactions[0]['hostRefNum'] ?? null) ? $query->transactions[0]['hostRefNum'] : null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
            installment: max(1, $installment),
        );
    }

    private function fromQuery(QueryResponse $query, string $orderId, int $amount): PaymentResponse
    {
        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException($query->resultDetail ?: 'PosNet query did not approve the payment.', $query->raw);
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
            transactionId: PosNetXml::pick($raw, 'hostlogkey'),
            orderId: $orderId,
            authCode: PosNetXml::pick($raw, 'authCode'),
            rrn: PosNetXml::pick($raw, 'hostlogkey'),
            resultCode: PosNetXml::pick($raw, 'approved') ?? PosNetXml::pick($raw, 'respCode'),
            resultDetail: PosNetXml::pick($raw, 'respText') ?? PosNetXml::pick($raw, 'mdErrorMessage'),
            raw: $raw,
            installment: max(1, $installment),
        );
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
                'fields' => PosNetXml::sanitize($form->fields),
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => $form->amount,
            ],
            installment: max(1, $installment),
        );
    }

    /**
     * @return array<string, string>
     */
    private function cardFields(Card $card, bool $includeHolder = true): array
    {
        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        $cvv = trim((string) ($card->cvv ?? ''));
        if ($pan === '' || $cvv === '') {
            throw new PaymentException('PosNet card number and CVV are required.');
        }

        $fields = [
            'ccno' => $pan,
            'expDate' => $card->expiryYyMm(),
            'cvc' => $cvv,
        ];
        if ($includeHolder) {
            $fields = ['cardHolderName' => trim((string) ($card->holderName ?? ''))] + $fields;
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function postXml(array $body, string $correlationId): array
    {
        $url = (string) ($this->endpoints['api'] ?? '');
        $this->assertHttps($url);
        $xml = PosNetXml::encode($body);
        $rawXml = $this->http->post($url, 'xmldata=' . rawurlencode($xml), [
            'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
            'Accept' => 'application/xml, text/xml, */*',
            'X-MERCHANT-ID' => $this->merchantId,
            'X-TERMINAL-ID' => $this->terminalId,
            'X-POSNET-ID' => $this->posnetId,
            'X-CORRELATION-ID' => substr(preg_replace('/[^A-Za-z0-9]/', '', $correlationId) ?: 'POSNET', 0, 24),
        ]);

        $decoded = PosNetXml::decode($rawXml);
        if ($decoded === null) {
            throw new GatewayException('PosNet response is unreadable; the result is uncertain.', ['body' => $rawXml]);
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    private function resolveEndpoints(array $defaults): array
    {
        $endpoints = $defaults;
        $api = trim((string) ($this->config['api_base_url'] ?? $this->config['payment_url'] ?? ''));
        $gateway3d = trim((string) ($this->config['gateway_3d_url'] ?? ''));
        if ($api !== '') {
            $endpoints['api'] = $api;
        }
        if ($gateway3d !== '') {
            $endpoints['gateway_3d'] = $gateway3d;
        }
        foreach (['api', 'gateway_3d'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function currencyCode(string $currency): string
    {
        $parsed = PosNetCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("PosNet currency [{$currency}] is not supported.");
        }

        return $parsed->bankCode();
    }

    private function assertCurrency(string $currency): void
    {
        $this->currencyCode($currency);
    }

    private function installment(int $installment): string
    {
        return $installment > 1 ? str_pad((string) $installment, 2, '0', STR_PAD_LEFT) : '00';
    }

    private function isThreeDModel(): bool
    {
        $model = strtolower(trim((string) ($this->config['payment_model'] ?? '3d')));

        return !in_array($model, ['nonsecure', 'non3d', 'regular'], true);
    }

    private function allowsNonSecure(): bool
    {
        return !empty($this->config['allow_non_secure']);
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

        throw new GatewayException('PosNet config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for PosNet.');
        }

        return $fallback;
    }

    private function queryAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = $query->transactions[0]['amount'] ?? null;
        if (!is_int($amount) || $amount <= 0) {
            throw new RefundException('PosNet sale amount could not be read for refund.', $query->raw);
        }

        return $amount;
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
            throw new GatewayException('PosNet endpoints must use HTTPS.');
        }
    }
}
