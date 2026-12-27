<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PosNetV1;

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
use OmniPayment\Gateways\PosNetV1\Support\PosNetV1Json;
use OmniPayment\Gateways\PosNetV1\Support\PosNetV1OrderId;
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
use OmniPayment\Support\Hash\PosNetV1Hash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class PosNetV1Gateway implements PaymentGatewayInterface, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsThreeD, SupportsPreAuth, SupportsCapture
{
    private HttpClient $http;

    private PosNetV1Hash $hash;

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
        private readonly string $bank = 'albaraka',
        private readonly string $gatewayName = 'albaraka',
    ) {
        $this->merchantId = $this->required(['merchant_id', 'merchantId']);
        $this->terminalId = $this->required(['terminal_id', 'terminalId']);
        $this->posnetId = $this->required(['posnet_id', 'posnetId']);
        $this->encKey = $this->required(['enc_key', 'encKey', 'secret_key', 'store_key']);
        $this->lang = strtoupper(trim((string) ($this->config['lang'] ?? 'TR'))) ?: 'TR';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $bankCatalog = $catalog['banks'][$this->bank][$mode] ?? [];

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($bankCatalog);
        $this->hash = new PosNetV1Hash();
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
            return $this->apiSale('Sale', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment);
        }

        $form = $request->card !== null
            ? $this->cardForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Sale', $request->card)
            : $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Sale');

        return $this->pendingForm($form, $request->installment, 'PosNet V1 3D form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->asPreAuth($this->confirmProvisioned($request->order?->id, $request->amount, $request->installment));
        }

        if ($request->card !== null && $this->allowsNonSecure()) {
            return $this->asPreAuth($this->apiSale('Auth', $request->amount, $request->currency, $request->order?->id, $request->card, $request->installment));
        }

        $form = $request->card !== null
            ? $this->cardForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth', $request->card)
            : $this->hostedForm($request->amount, $request->currency, $request->order?->id, $request->installment, 'Auth');

        return $this->asPreAuth($this->pendingForm($form, $request->installment, 'PosNet V1 3D PreAuth form is ready; authorization completes after callback verification.'));
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->buildForm($request, (int) ($this->config['installment'] ?? 1), 'Sale', null);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for PosNet V1 3D form.');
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
                'fields' => PosNetV1Json::sanitize($form->fields),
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
            mdStatus: PosNetV1Json::pick($request->payload, 'MdStatus'),
            eci: PosNetV1Json::pick($request->payload, 'ECI'),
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
        $payload = $this->basePayload('MerchantNo:TerminalNo');
        $payload['OrderId'] = PosNetV1OrderId::followUp($orderId, $this->isThreeDModel());
        $payload['MAC'] = $this->hash->fromParams($payload, $payload['MACParams'], $this->encKey);
        $raw = $this->postJson('TransactionInquiry', $payload);

        $tx = $this->inquiryTransaction($raw);
        $code = PosNetV1Json::responseCode($raw);
        $type = strtoupper((string) ($tx['TransactionType'] ?? ''));
        $txStatus = (string) ($tx['TransactionStatus'] ?? '');
        $amount = isset($tx['Amount']) ? (int) $tx['Amount'] : null;
        $reference = PosNetV1Json::stringOrNull($tx['ReferenceCode'] ?? $raw['ReferenceCode'] ?? null);

        $status = match (true) {
            in_array($type, ['REVERSE', 'SALEREVERSE', 'SALE_REVERSE'], true) => 'cancelled',
            in_array($type, ['RETURN', 'REFUND'], true) => 'refunded',
            PosNetV1Json::isSuccessful($raw) && $txStatus === '1' && $type === 'AUTH' => 'authorized',
            PosNetV1Json::isSuccessful($raw) && ($txStatus === '1' || $type === 'SALE' || $type === 'CAPTURE') => 'paid',
            $code !== null && !PosNetV1Json::isSuccessful($raw) => 'failed',
            default => 'pending',
        };

        $response = new QueryResponse(
            success: $status === 'paid',
            resultCode: $code,
            resultDetail: PosNetV1Json::responseText($raw),
            transactions: [[
                'orderId' => $orderId,
                'transactionid' => $reference,
                'amount' => $amount,
                'txnType' => $type !== '' ? $type : null,
                'authCode' => PosNetV1Json::stringOrNull($tx['AuthCode'] ?? $raw['AuthCode'] ?? null),
                'hostRefNum' => $reference,
            ]],
            raw: PosNetV1Json::sanitize($raw),
            pending: $status === 'pending',
            status: $status,
        );

        if (($response->success || $response->status === 'authorized') && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('PosNet V1 query amount does not match.', $raw);
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'PosNet V1 query failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $reference = $this->referenceCode($request->transactionId, $orderId, CancelException::class);
        $payload = $this->basePayload('MerchantNo:TerminalNo:ReferenceCode:OrderId');
        $payload['ReferenceCode'] = $reference;
        $payload['OrderId'] = PosNetV1OrderId::followUp($orderId, $this->isThreeDModel());
        $payload['TransactionType'] = 'Sale';
        $payload['MAC'] = $this->hash->fromParams($payload, $payload['MACParams'], $this->encKey);
        $raw = $this->postJson('Reverse', $payload);

        if (!PosNetV1Json::isSuccessful($raw)) {
            throw new CancelException(PosNetV1Json::responseText($raw) ?: 'PosNet V1 cancel failed.', $raw);
        }

        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            orderId: $orderId,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            resultCode: PosNetV1Json::responseCode($raw),
            resultDetail: PosNetV1Json::responseText($raw),
            raw: PosNetV1Json::sanitize($raw),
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
        $reference = $this->referenceCode($request->transactionId, $orderId, CaptureException::class);
        if ($request->amount < 0) {
            throw new CaptureException('PosNet V1 capture amount must be greater than 0.');
        }
        $amount = $request->amount > 0 ? $request->amount : $this->queryAmount($orderId);
        $payload = $this->basePayload('MerchantNo:TerminalNo');
        $payload['Amount'] = $amount;
        $payload['CurrencyCode'] = $this->currencyCode($request->currency);
        $payload['ReferenceCode'] = $reference;
        $payload['InstallmentCount'] = '0';
        $payload['InstallmentType'] = 'N';
        $payload['MAC'] = $this->hash->fromParams($payload, $payload['MACParams'], $this->encKey);
        $raw = $this->postJson('Capture', $payload);

        if (!PosNetV1Json::isSuccessful($raw)) {
            throw new CaptureException(PosNetV1Json::responseText($raw) ?: 'PosNet V1 capture failed.', $raw);
        }

        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Captured,
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            orderId: $orderId,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            resultCode: PosNetV1Json::responseCode($raw),
            resultDetail: PosNetV1Json::responseText($raw),
            raw: PosNetV1Json::sanitize($raw),
        );
    }

    private function hostedForm(int $amount, string $currency, ?string $orderId, int $installment, string $tranType): PaymentFormResponse
    {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        if ($successUrl === '') {
            throw new PaymentException('PosNet V1 pay() requires config success_url; otherwise use createPaymentForm().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order(trim((string) $orderId)),
            successUrl: $successUrl,
            errorUrl: $successUrl,
            currency: $currency,
        ), $installment, $tranType, null);
    }

    private function cardForm(int $amount, string $currency, ?string $orderId, int $installment, string $tranType, Card $card): PaymentFormResponse
    {
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        if ($successUrl === '') {
            throw new PaymentException('PosNet V1 pay() requires config success_url; otherwise use createThreeDForm().');
        }

        return $this->buildForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order(trim((string) $orderId)),
            successUrl: $successUrl,
            errorUrl: $successUrl,
            currency: $currency,
        ), $installment, $tranType, $card);
    }

    private function buildForm(PaymentFormRequest $request, int $installment, string $tranType, ?Card $card): PaymentFormResponse
    {
        if ($request->amount <= 0) {
            throw new PaymentException('PosNet V1 amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        $successUrl = trim($request->successUrl);
        if ($successUrl === '' || parse_url($successUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('PosNet V1 successUrl must use HTTPS.');
        }

        $fields = [
            'MerchantNo' => $this->merchantId,
            'TerminalNo' => $this->terminalId,
            'PosnetID' => $this->posnetId,
            'TransactionType' => $tranType,
            'OrderId' => PosNetV1OrderId::payment($orderId),
            'Amount' => (string) $request->amount,
            'CurrencyCode' => $this->currencyCode($request->currency),
            'MerchantReturnURL' => $successUrl,
            'InstallmentCount' => $installment > 1 ? (string) $installment : '0',
            'Language' => $this->lang,
            'TxnState' => 'INITIAL',
            'OpenNewWindow' => '0',
        ];

        if ($card !== null) {
            $pan = preg_replace('/\D+/', '', $card->number) ?? '';
            $cvv = trim((string) ($card->cvv ?? ''));
            if ($pan === '' || $cvv === '') {
                throw new PaymentException('PosNet V1 card number and CVV are required.');
            }
            $fields['CardNo'] = $pan;
            $fields['ExpiredDate'] = $card->expiryYyMm();
            $fields['Cvv'] = $cvv;
            $fields['CardHolderName'] = trim((string) ($card->holderName ?? ''));
            $fields['MacParams'] = 'MerchantNo:TerminalNo:CardNo:Cvc2:ExpireDate:Amount';
            $fields['UseOOS'] = '0';
            $fields['Mac'] = $this->hash->formMac($this->merchantId, $this->terminalId, (string) $request->amount, $this->encKey, $pan, $cvv, $card->expiryYyMm());
        } else {
            $fields['MacParams'] = 'MerchantNo:TerminalNo:Amount';
            $fields['UseOOS'] = '1';
            $fields['Mac'] = $this->hash->formMac($this->merchantId, $this->terminalId, (string) $request->amount, $this->encKey);
        }

        $action = (string) ($this->endpoints['gateway_3d'] ?? '');
        $this->assertHttps($action);

        return new PaymentFormResponse(
            action: $action,
            html: $this->formBuilder->build($action, $fields, 'PosNet V1'),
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
        if ($orderId === '' || $amount <= 0) {
            throw new VerificationException('orderId and amount are required for PosNet V1 3D verification.');
        }

        $macParams = PosNetV1Json::pick($payload, 'MacParams') ?? PosNetV1Json::pick($payload, 'MACParams') ?? '';
        $mac = PosNetV1Json::pick($payload, 'Mac') ?? PosNetV1Json::pick($payload, 'MAC') ?? '';
        if ($macParams === '' || $mac === '') {
            throw new VerificationException('PosNet V1 callback is missing Mac or MacParams.', PosNetV1Json::sanitize($payload));
        }
        foreach (['MdStatus', 'SecureTransactionId', 'CAVV', 'ECI'] as $required) {
            if (!str_contains($macParams, $required)) {
                throw new VerificationException("PosNet V1 callback MacParams must include {$required}.", PosNetV1Json::sanitize($payload));
            }
        }
        if (!$this->hash->verify($mac, $this->hash->fromParams($payload, $macParams, $this->encKey))) {
            throw new VerificationException('PosNet V1 callback signature verification failed.', PosNetV1Json::sanitize($payload));
        }

        $mdStatus = PosNetV1Json::pick($payload, 'MdStatus') ?? '';
        if ($mdStatus !== '1') {
            return $this->failedPayment($orderId, $payload, $installment);
        }

        $body = $this->basePayload('MerchantNo:TerminalNo:SecureTransactionId:CavvData:Eci:MdStatus');
        $body['IsTDSecureMerchant'] = 'Y';
        $body['ThreeDSecureData'] = [
            'SecureTransactionId' => PosNetV1Json::pick($payload, 'SecureTransactionId') ?? '',
            'CavvData' => PosNetV1Json::pick($payload, 'CAVV') ?? '',
            'Eci' => PosNetV1Json::pick($payload, 'ECI') ?? '',
            'MdStatus' => (int) $mdStatus,
            'MD' => PosNetV1Json::pick($payload, 'MD') ?? '',
        ];
        $body['Amount'] = $amount;
        $body['CurrencyCode'] = $this->currencyCode($currency);
        $body['PointAmount'] = 0;
        $body['OrderId'] = PosNetV1OrderId::payment($orderId);
        $body['InstallmentCount'] = $installment > 1 ? (string) $installment : '0';
        $body['InstallmentType'] = $installment > 1 ? 'Y' : 'N';
        $body['MAC'] = $this->hash->threeDMac(
            $this->merchantId,
            $this->terminalId,
            (string) $body['ThreeDSecureData']['SecureTransactionId'],
            (string) $body['ThreeDSecureData']['CavvData'],
            (string) $body['ThreeDSecureData']['Eci'],
            $mdStatus,
            $this->encKey,
        );

        $tranType = strcasecmp((string) (PosNetV1Json::pick($payload, 'TransactionType') ?? 'Sale'), 'Auth') === 0 ? 'Auth' : 'Sale';
        $raw = $this->postJson($tranType, $body);
        if (!PosNetV1Json::isSuccessful($raw)) {
            return $this->failedPayment($orderId, $raw, $installment);
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $amount));
        } catch (QueryException $e) {
            throw new VerificationException($e->getMessage() ?: 'PosNet V1 query did not approve the payment.', $e->context(), previous: $e);
        }

        $authorized = $query->status === 'authorized' || $tranType === 'Auth';

        return new PaymentResponse(
            success: true,
            status: $authorized && !$query->success ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode') ?? ($query->transactions[0]['transactionid'] ?? null),
            orderId: $orderId,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode'),
            resultCode: PosNetV1Json::responseCode($raw),
            resultDetail: PosNetV1Json::responseText($raw),
            raw: [
                'callback' => PosNetV1Json::sanitize($payload),
                'provision' => PosNetV1Json::sanitize($raw),
                'query' => $query->raw,
            ],
            installment: max(1, $installment),
        );
    }

    private function apiSale(string $type, int $amount, string $currency, ?string $orderId, Card $card, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        if ($resolved === '') {
            throw new PaymentException('order.id is required for PosNet V1 pay().');
        }

        $pan = preg_replace('/\D+/', '', $card->number) ?? '';
        $cvv = trim((string) ($card->cvv ?? ''));
        $payload = $this->basePayload('MerchantNo:TerminalNo:CardNo:Cvc2:ExpireDate:Amount');
        $payload['CardInformationData'] = [
            'CardNo' => $pan,
            'ExpireDate' => $card->expiryYyMm(),
            'Cvc2' => $cvv,
            'CardHolderName' => trim((string) ($card->holderName ?? '')),
        ];
        $payload['Amount'] = $amount;
        $payload['CurrencyCode'] = $this->currencyCode($currency);
        $payload['OrderId'] = PosNetV1OrderId::payment($resolved);
        $payload['InstallmentCount'] = $installment > 1 ? (string) $installment : '0';
        $payload['InstallmentType'] = $installment > 1 ? 'Y' : 'N';
        $payload['MAC'] = $this->hash->fromParams($payload, $payload['MACParams'], $this->encKey);
        $raw = $this->postJson($type, $payload);

        if (!PosNetV1Json::isSuccessful($raw)) {
            throw new PaymentException(PosNetV1Json::responseText($raw) ?: 'PosNet V1 payment failed.', PosNetV1Json::sanitize($raw));
        }

        return new PaymentResponse(
            success: true,
            status: $type === 'Auth' ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode'),
            orderId: $resolved,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode'),
            resultCode: PosNetV1Json::responseCode($raw),
            resultDetail: PosNetV1Json::responseText($raw),
            raw: PosNetV1Json::sanitize($raw),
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
            throw new RefundException('PosNet V1 refund amount must be greater than 0.');
        }

        $reference = $this->referenceCode($transactionId, $orderId, RefundException::class);
        $payload = $this->basePayload('MerchantNo:TerminalNo:ReferenceCode:OrderId');
        $payload['ReferenceCode'] = $reference;
        $payload['OrderId'] = PosNetV1OrderId::followUp($orderId, $this->isThreeDModel());
        $payload['TransactionType'] = 'Sale';
        $payload['Amount'] = $amount;
        $payload['CurrencyCode'] = $this->currencyCode($currency);
        $payload['MAC'] = $this->hash->fromParams($payload, $payload['MACParams'], $this->encKey);
        $raw = $this->postJson('Return', $payload);

        if (!PosNetV1Json::isSuccessful($raw)) {
            throw new RefundException(PosNetV1Json::responseText($raw) ?: 'PosNet V1 refund failed.', $raw);
        }

        return new $class(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            orderId: $orderId,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode') ?? $reference,
            resultCode: PosNetV1Json::responseCode($raw),
            resultDetail: PosNetV1Json::responseText($raw),
            raw: PosNetV1Json::sanitize($raw),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function basePayload(string $macParams): array
    {
        return [
            'ApiType' => 'JSON',
            'ApiVersion' => 'V100',
            'MerchantNo' => $this->merchantId,
            'TerminalNo' => $this->terminalId,
            'PaymentInstrumentType' => 'CARD',
            'IsEncrypted' => 'N',
            'IsMailOrder' => 'N',
            'MACParams' => $macParams,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $operation, array $payload): array
    {
        $base = rtrim((string) ($this->endpoints['api'] ?? ''), '/');
        $url = $base . '/' . $operation;
        $this->assertHttps($url);

        return $this->http->postJson($url, $payload);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private function inquiryTransaction(array $raw): array
    {
        $rows = $raw['TransactionData'] ?? null;
        if (!is_array($rows)) {
            return [];
        }
        if (!array_is_list($rows)) {
            return $rows;
        }
        foreach ($rows as $item) {
            if (is_array($item) && (string) ($item['TransactionStatus'] ?? '') === '1') {
                return $item;
            }
        }
        $last = $rows[array_key_last($rows)] ?? [];

        return is_array($last) ? $last : [];
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function referenceCode(?string $transactionId, string $orderId, string $exception): string
    {
        $given = trim((string) $transactionId);
        if ($given !== '' && $given !== $orderId) {
            return $given;
        }

        $query = $this->query(new QueryRequest(orderId: $orderId));
        $reference = $query->transactions[0]['hostRefNum'] ?? $query->transactions[0]['transactionid'] ?? null;
        if (!is_string($reference) || trim($reference) === '') {
            throw new $exception('PosNet V1 ReferenceCode could not be read from query.', $query->raw);
        }

        return trim($reference);
    }

    private function confirmProvisioned(?string $orderId, int $amount, int $installment): PaymentResponse
    {
        $resolved = trim((string) $orderId);
        $query = $this->query(new QueryRequest(orderId: $resolved, amount: $amount));
        if (!$query->success && $query->status !== 'authorized') {
            throw new PaymentException($query->resultDetail ?: 'PosNet V1 payment was not confirmed.', $query->raw);
        }

        return $this->fromQuery($query, $resolved, $amount);
    }

    private function fromQuery(QueryResponse $query, string $orderId, int $amount): PaymentResponse
    {
        $authorized = $query->status === 'authorized';
        if (!$query->success && !$authorized) {
            throw new VerificationException($query->resultDetail ?: 'PosNet V1 query did not approve the payment.', $query->raw);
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
            transactionId: PosNetV1Json::pick($raw, 'ReferenceCode'),
            orderId: $orderId,
            authCode: PosNetV1Json::pick($raw, 'AuthCode'),
            rrn: PosNetV1Json::pick($raw, 'ReferenceCode'),
            resultCode: PosNetV1Json::responseCode($raw) ?? PosNetV1Json::pick($raw, 'MdStatus'),
            resultDetail: PosNetV1Json::responseText($raw) ?? PosNetV1Json::pick($raw, 'MdErrorMessage'),
            raw: PosNetV1Json::sanitize($raw),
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
                'fields' => PosNetV1Json::sanitize($form->fields),
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => $form->amount,
            ],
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
        $api = trim((string) ($this->config['api_base_url'] ?? $this->config['payment_url'] ?? ''));
        $gateway3d = trim((string) ($this->config['gateway_3d_url'] ?? ''));
        if ($api !== '') {
            $endpoints['api'] = rtrim($api, '/');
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
        $parsed = PosNetV1Currency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("PosNet V1 currency [{$currency}] is not supported.");
        }

        return $parsed->bankCode();
    }

    private function assertCurrency(string $currency): void
    {
        $this->currencyCode($currency);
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

        throw new GatewayException('PosNet V1 config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for PosNet V1.');
        }

        return $fallback;
    }

    private function queryAmount(string $orderId): int
    {
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = $query->transactions[0]['amount'] ?? null;
        if (!is_int($amount) || $amount <= 0) {
            throw new RefundException('PosNet V1 sale amount could not be read for refund.', $query->raw);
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
            throw new GatewayException('PosNet V1 endpoints must use HTTPS.');
        }
    }
}
