<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Moka;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsBinQuery;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsWebhookAcknowledgement;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Moka\Support\MokaJson;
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
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\MokaHash;
use OmniPayment\Support\Http\HttpClient;

final class MokaGateway implements
    PaymentGatewayInterface,
    SupportsThreeD,
    SupportsPaymentForm,
    SupportsQuery,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPreAuth,
    SupportsCapture,
    SupportsInstallmentQuery,
    SupportsQueryDetailed,
    SupportsBinQuery,
    SupportsWebhookAcknowledgement
{
    private HttpClient $http;

    private MokaHash $hash;

    private string $apiBase;

    private string $webPosBase;

    private string $dealerCode;

    private string $username;

    private string $password;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->dealerCode = $this->required(['dealer_code', 'dealerCode', 'merchant_id']);
        $this->username = $this->required(['username']);
        $this->password = $this->required(['password']);

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $apiOverride = trim((string) ($this->config['api_base_url'] ?? $this->config['base_url'] ?? ''));
        $webOverride = trim((string) ($this->config['webpos_base_url'] ?? ''));
        $this->apiBase = rtrim($apiOverride !== '' ? $apiOverride : (string) ($endpoints[$mode]['api'] ?? ''), '/');
        $this->webPosBase = rtrim($webOverride !== '' ? $webOverride : (string) ($endpoints[$mode]['webpos'] ?? ''), '/');
        $this->assertHttps($this->apiBase);
        $this->assertHttps($this->webPosBase);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->hash = new MokaHash();
    }

    public function name(): string
    {
        return 'moka';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->card !== null && !empty($this->config['allow_non_secure'])) {
            return $this->directPayment($request, $orderId, false);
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

            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Pending,
                transactionId: null,
                orderId: $orderId,
                authCode: null,
                rrn: null,
                resultCode: null,
                resultDetail: 'Moka 3D form is ready; collection completes after callback verification.',
                raw: [
                    'html' => $form->html,
                    'Url' => $form->acsUrl,
                    'CodeForHash' => $form->verifyEnrollmentRequestId,
                    'OtherTrxCode' => $orderId,
                ],
                installment: max(1, $request->installment),
            );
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
            resultDetail: 'Moka payment page is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->action,
                'html' => $form->html,
                'fields' => $form->fields,
                'CodeForHash' => $form->fields['CodeForHash'] ?? null,
                'OtherTrxCode' => $orderId,
            ],
            installment: max(1, $request->installment),
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->verifyEnrollmentRequestId, PaymentException::class);
        $started = $this->startThreeD(
            $request->card,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            $request->successUrl,
            $request->clientIp,
            $request->order?->description,
            false,
        );

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'pending',
            acsUrl: $started['url'],
            paReq: null,
            md: $started['code'],
            verifyEnrollmentRequestId: $started['code'],
            html: $started['html'],
            fields: ['CodeForHash' => $started['code'], 'OtherTrxCode' => $orderId],
            raw: MokaJson::sanitize($started['raw']),
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payload = $request->payload;
        $code = trim($request->verifyEnrollmentRequestId);
        if ($code === '') {
            throw new VerificationException('Moka verify requires CodeForHash in verifyEnrollmentRequestId.');
        }
        $hashValue = (string) ($payload['hashValue'] ?? $payload['HashValue'] ?? '');
        $result = $this->hash->verifyCallback($code, $hashValue);
        if ($result === null) {
            throw new VerificationException('Moka callback hash is invalid.', MokaJson::sanitize($payload));
        }

        $trxCode = MokaJson::stringOrNull($payload['trxCode'] ?? $payload['TrxCode'] ?? null);
        $orderId = MokaJson::stringOrNull($payload['OtherTrxCode'] ?? $payload['otherTrxCode'] ?? null);
        if ($result && $orderId !== null) {
            try {
                $query = $this->query(new QueryRequest(orderId: $orderId, amount: $request->amount));
                $result = $query->success;
                $trxCode = MokaJson::stringOrNull($query->transactions[0]['VirtualPosOrderId'] ?? null) ?? $trxCode;
                $payload = $payload + ['query' => $query->raw];
            } catch (QueryException) {
                // Hash already confirmed the 3D result; query is a second check when the sale is listed.
            }
        }

        return new VerifyResponse(
            success: $result,
            status: $result ? 'paid' : 'failed',
            mdStatus: null,
            eci: null,
            cavv: null,
            mpiTransactionId: $trxCode,
            raw: MokaJson::sanitize($payload),
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $this->assertAmount($request->amount, PaymentException::class);
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $orderId = $this->orderId($request->order->id, null, PaymentException::class);
        $raw = $this->post($this->webPosBase . '/Api/WebPos/CreateWebPosRequest', [
            'WebPosRequest' => [
                'Amount' => MokaJson::amount($request->amount),
                'Currency' => MokaJson::currency($request->currency),
                'InstallmentNumber' => 1,
                'OtherTrxCode' => $orderId,
                'ClientWebPosTypeId' => 1,
                'IsThreeD' => 1,
                'IsPoolPayment' => 0,
                'IsPreAuth' => 0,
                'IsTokenized' => 0,
                'Description' => mb_substr((string) ($request->order->description ?? ''), 0, 200),
                'ReturnHash' => 1,
                'RedirectUrl' => $request->successUrl,
                'RedirectType' => 0,
                'BuyerInformation' => $this->buyer($request->buyer, $request->customerEmail),
            ],
        ], 'PaymentDealerAuthentication');

        $data = MokaJson::data($raw);
        $url = MokaJson::stringOrNull($data['Url'] ?? null);
        $code = MokaJson::stringOrNull($data['CodeForHash'] ?? null);
        if (!MokaJson::success($raw) || $url === null || $code === null || !MokaJson::isMokaUrl($url)) {
            throw new PaymentException(MokaJson::message($raw) ?: 'Moka payment page could not be created.', MokaJson::sanitize($raw));
        }

        return new PaymentFormResponse(
            action: $url,
            html: $this->redirectHtml($url),
            fields: ['CodeForHash' => $code, 'OtherTrxCode' => $orderId],
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $code = MokaJson::stringOrNull($request->requestId)
            ?? MokaJson::stringOrNull($request->payload['CodeForHash'] ?? null);
        if ($request->payload !== []) {
            if ($code === null) {
                throw new VerificationException('Moka payment form verify requires CodeForHash in requestId.');
            }
            $verify = $this->verify(new VerifyRequest(
                payload: $request->payload,
                verifyEnrollmentRequestId: $code,
                amount: $request->amount,
                currency: $request->currency,
            ));
            if (!$verify->success) {
                return new PaymentResponse(
                    success: false,
                    status: TransactionStatus::Failed,
                    transactionId: $verify->mpiTransactionId,
                    orderId: $request->orderId,
                    authCode: null,
                    rrn: null,
                    resultCode: MokaJson::stringOrNull($request->payload['resultCode'] ?? null),
                    resultDetail: MokaJson::stringOrNull($request->payload['resultMessage'] ?? null),
                    raw: $verify->raw,
                );
            }
        }

        $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

        return new PaymentResponse(
            success: $query->success,
            status: $query->pending ? TransactionStatus::Pending : ($query->success ? TransactionStatus::Paid : TransactionStatus::Failed),
            transactionId: MokaJson::stringOrNull($query->transactions[0]['VirtualPosOrderId'] ?? $query->raw['Data']['PaymentDetail']['DealerPaymentId'] ?? null),
            orderId: $request->orderId,
            authCode: null,
            rrn: null,
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = MokaJson::stringOrNull($request->orderId);
        $paymentId = MokaJson::stringOrNull($request->transactionId);
        if ($orderId === null && $paymentId === null) {
            throw new QueryException('Moka query requires orderId as OtherTrxCode or transactionId as PaymentId.');
        }

        $raw = $this->dealerPost('/PaymentDealer/GetDealerPaymentTrxDetailList', [
            'PaymentId' => $paymentId !== null && ctype_digit($paymentId) ? $paymentId : '',
            'OtherTrxCode' => $orderId ?? '',
        ]);
        if (!MokaJson::approved($raw) && !MokaJson::success($raw)) {
            throw new QueryException(MokaJson::message($raw) ?: 'Moka payment could not be queried.', MokaJson::sanitize($raw));
        }

        $detail = MokaJson::paymentDetail($raw);
        if ($request->amount !== null && isset($detail['Amount']) && is_numeric($detail['Amount'])) {
            if (Currency::toMinor((string) $detail['Amount']) !== $request->amount) {
                throw new QueryException('Moka payment amount does not match.', MokaJson::sanitize($raw));
            }
        }

        $paid = MokaJson::paid($detail);
        $authorized = MokaJson::authorized($detail);
        $pending = MokaJson::pending($detail);

        return new QueryResponse(
            success: $paid || $authorized,
            resultCode: MokaJson::stringOrNull($detail['PaymentStatus'] ?? $raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            transactions: MokaJson::transactions($raw),
            raw: MokaJson::sanitize($raw),
            pending: $pending,
            status: $paid ? 'paid' : ($authorized ? 'authorized' : ($pending ? 'pending' : 'failed')),
        );
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $ids = $this->trxIds($request->referenceTransactionId, $request->transactionId);
        $raw = $this->dealerPost('/PaymentDealer/DoVoid', [
            'VirtualPosOrderId' => $ids['virtual'],
            'OtherTrxCode' => $ids['other'],
            'ClientIP' => $this->clientIp($request->clientIp, CancelException::class),
            'VoidRefundReason' => 2,
        ]);
        if (!MokaJson::approved($raw)) {
            throw new CancelException(MokaJson::message($raw) ?: 'Moka cancel failed.', MokaJson::sanitize($raw));
        }

        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: $ids['virtual'] !== '' ? $ids['virtual'] : $ids['other'],
            orderId: $ids['other'] !== '' ? $ids['other'] : null,
            authCode: null,
            rrn: null,
            resultCode: MokaJson::stringOrNull(MokaJson::data($raw)['ResultCode'] ?? $raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            raw: MokaJson::sanitize($raw),
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        return $this->refundAmount($request->referenceTransactionId, $request->orderId, $request->amount, false);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $response = $this->refundAmount($request->referenceTransactionId, $request->orderId, $request->amount, true);

        return new PartialRefundResponse(
            success: $response->success,
            status: $response->status,
            transactionId: $response->transactionId,
            orderId: $response->orderId,
            authCode: $response->authCode,
            rrn: $response->rrn,
            resultCode: $response->resultCode,
            resultDetail: $response->resultDetail,
            raw: $response->raw,
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $orderId = $this->orderId($request->order?->id, $request->transactionId, PaymentException::class);
        if ($request->card === null) {
            throw new PaymentException('Moka preAuth requires card.');
        }
        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('Moka preAuth requires allow_non_secure; otherwise start a 3D payment with IsPreAuth.');
        }
        $paid = $this->directPayment(new PaymentRequest(
            amount: $request->amount,
            currency: $request->currency,
            card: $request->card,
            order: $request->order ?? new Order($orderId),
            customer: $request->customer,
            clientIp: $request->clientIp,
            installment: $request->installment,
            transactionId: $orderId,
        ), $orderId, true);

        return new PreAuthResponse(
            success: $paid->success,
            status: TransactionStatus::Authorized,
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

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $ids = $this->trxIds($request->referenceTransactionId, $request->transactionId);
        $this->assertAmount($request->amount, CaptureException::class);
        $raw = $this->dealerPost('/PaymentDealer/DoCapture', [
            'VirtualPosOrderId' => $ids['virtual'],
            'OtherTrxCode' => $ids['other'],
            'Amount' => MokaJson::amount($request->amount),
            'ClientIP' => $this->clientIp($request->clientIp, CaptureException::class),
        ]);
        if (!MokaJson::approved($raw)) {
            throw new CaptureException(MokaJson::message($raw) ?: 'Moka capture failed.', MokaJson::sanitize($raw));
        }

        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Captured,
            transactionId: $ids['virtual'] !== '' ? $ids['virtual'] : $ids['other'],
            orderId: $ids['other'] !== '' ? $ids['other'] : null,
            authCode: null,
            rrn: null,
            resultCode: MokaJson::stringOrNull(MokaJson::data($raw)['ResultCode'] ?? $raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            raw: MokaJson::sanitize($raw),
        );
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for Moka queryDetailed.');
        }

        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = null;
        if (isset($query->raw['Data']['PaymentDetail']['Amount']) && is_numeric($query->raw['Data']['PaymentDetail']['Amount'])) {
            $amount = Currency::toMinor((string) $query->raw['Data']['PaymentDetail']['Amount']);
        }

        $refunds = [];
        $refundTotal = 0;
        $cancelled = false;
        foreach (MokaJson::transactions($query->raw) as $row) {
            $trxType = (int) ($row['TrxType'] ?? 0);
            $trxStatus = (int) ($row['TrxStatus'] ?? 0);
            if ($trxStatus !== 1) {
                continue;
            }
            if ($trxType === 3) {
                $cancelled = true;
                continue;
            }
            if ($trxType !== 4) {
                continue;
            }
            $rowAmount = isset($row['Amount']) && is_numeric($row['Amount']) ? Currency::toMinor((string) $row['Amount']) : null;
            $refundTotal += $rowAmount ?? 0;
            $refunds[] = [
                'referenceNumber' => MokaJson::stringOrNull($row['VirtualPosOrderId'] ?? $row['TrxCode'] ?? null) ?? $orderId,
                'amount' => $rowAmount,
                'transactionDate' => MokaJson::stringOrNull($row['TrxDate'] ?? $row['PaymentDate'] ?? null),
            ];
        }

        $detail = MokaJson::paymentDetail($query->raw);
        $paymentStatus = (int) ($detail['PaymentStatus'] ?? 0);
        $status = $query->status ?? 'failed';
        if ($cancelled || $paymentStatus === 3) {
            $status = 'cancelled';
        } elseif ($refundTotal > 0 || $paymentStatus === 4) {
            $status = 'refunded';
        }

        return new QueryDetailedResponse(
            success: $query->success || $refunds !== [] || in_array($status, ['cancelled', 'refunded'], true),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            orderId: $orderId,
            status: $status,
            transactionAmount: $amount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $amount !== null ? $amount - $refundTotal : null,
            refunds: $refunds,
            raw: $query->raw,
            pending: $query->pending,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        $bin = preg_replace('/\D+/', '', $binNumber) ?? $binNumber;
        $bin = substr($bin, 0, 8);
        if (strlen($bin) < 6) {
            throw new QueryException('Moka BIN number must be 6 or 8 digits.');
        }

        $raw = $this->post($this->apiBase . '/PaymentDealer/GetBankCardInformation', [
            'BankCardInformationRequest' => [
                'BinNumber' => $bin,
            ],
        ], 'PaymentDealerAuthentication');
        if (!MokaJson::success($raw)) {
            throw new QueryException(MokaJson::message($raw) ?: 'Moka BIN query failed.', MokaJson::sanitize($raw));
        }

        return MokaJson::sanitize($raw);
    }

    public function webhookAcknowledgement(bool $handled = true): string
    {
        return $handled ? 'OK' : '';
    }

    public function webhookAcknowledgementContentType(): string
    {
        return 'text/plain';
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $bin = substr(preg_replace('/\D+/', '', $request->card->number) ?? '', 0, 8);
        if (strlen($bin) < 6) {
            throw new PaymentException('Moka installment query requires a card BIN.');
        }
        $raw = $this->dealerPost('/PaymentDealer/DoCalcPaymentAmount', [
            'BinNumber' => $bin,
            'Currency' => MokaJson::currency($request->currency),
            'OrderAmount' => MokaJson::amount($request->amount),
            'InstallmentNumber' => max(1, $request->installment),
            'IsThreeD' => 1,
        ]);
        $data = MokaJson::data($raw);
        $payable = $data['PaymentAmount'] ?? null;

        return new InstallmentQueryResponse(
            success: MokaJson::approved($raw) || MokaJson::success($raw),
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: is_numeric($payable) ? Currency::toMinor((string) $payable) : null,
            currency: $request->currency,
            transactionId: null,
            resultCode: MokaJson::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            raw: MokaJson::sanitize($raw),
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    private function directPayment(PaymentRequest $request, string $orderId, bool $preAuth): PaymentResponse
    {
        if ($request->card === null) {
            throw new PaymentException('Moka Non3D payment requires card.');
        }
        $this->assertAmount($request->amount, PaymentException::class);
        $raw = $this->dealerPost('/PaymentDealer/DoDirectPayment', $this->cardPayload(
            $request->card,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            $request->clientIp ?: $request->customer?->ip,
            $request->order?->description,
            $preAuth,
            $request->customer,
        ));
        if (!MokaJson::approved($raw)) {
            throw new PaymentException(MokaJson::message($raw) ?: 'Moka payment failed.', MokaJson::sanitize($raw));
        }
        $data = MokaJson::data($raw);
        $trx = MokaJson::stringOrNull($data['VirtualPosOrderId'] ?? null);

        return new PaymentResponse(
            success: true,
            status: $preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid,
            transactionId: $trx,
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: MokaJson::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            raw: MokaJson::sanitize($raw),
            installment: max(1, $request->installment),
        );
    }

    /**
     * @return array{url: string, code: string, html: string, raw: array<string, mixed>}
     */
    private function startThreeD(
        Card $card,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        string $redirectUrl,
        ?string $clientIp,
        ?string $description,
        bool $preAuth,
    ): array {
        $this->assertAmount($amount, PaymentException::class);
        $this->assertHttpsUrl($redirectUrl, 'RedirectUrl');
        $payload = $this->cardPayload($card, $orderId, $amount, $currency, $installment, $clientIp, $description, $preAuth, null);
        $payload['ReturnHash'] = 1;
        $payload['RedirectUrl'] = $redirectUrl;
        $payload['RedirectType'] = 0;
        $raw = $this->dealerPost('/PaymentDealer/DoDirectPaymentThreeD', $payload);
        $data = MokaJson::data($raw);
        $url = MokaJson::stringOrNull($data['Url'] ?? null);
        $code = MokaJson::stringOrNull($data['CodeForHash'] ?? null);
        if (!MokaJson::success($raw) || $url === null || $code === null || !MokaJson::isMokaUrl($url)) {
            throw new PaymentException(MokaJson::message($raw) ?: 'Moka 3D payment could not be started.', MokaJson::sanitize($raw));
        }

        return [
            'url' => $url,
            'code' => $code,
            'html' => $this->redirectHtml($url),
            'raw' => $raw,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cardPayload(
        Card $card,
        string $orderId,
        int $amount,
        string $currency,
        int $installment,
        ?string $clientIp,
        ?string $description,
        bool $preAuth,
        ?Customer $customer,
    ): array {
        $year = preg_replace('/\D+/', '', $card->expireYear) ?? '';
        if (strlen($year) === 2) {
            $year = '20' . $year;
        }

        return [
            'CardHolderFullName' => (string) ($card->holderName ?: 'Card Holder'),
            'CardNumber' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'ExpMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'ExpYear' => $year,
            'CvcNumber' => (string) ($card->cvv ?? ''),
            'Amount' => MokaJson::amount($amount),
            'Currency' => MokaJson::currency($currency),
            'InstallmentNumber' => max(1, $installment),
            'ClientIP' => $this->clientIp($clientIp, PaymentException::class),
            'OtherTrxCode' => $orderId,
            'IsPoolPayment' => 0,
            'IsTokenized' => 0,
            'Software' => mb_substr((string) ($this->config['software'] ?? 'omnipayment'), 0, 30),
            'Description' => mb_substr((string) ($description ?? ''), 0, 200),
            'IsPreAuth' => $preAuth ? 1 : 0,
            'BuyerInformation' => $this->buyer(
                $customer?->name ? ['name' => $customer->name] : null,
                $customer?->email,
            ),
        ];
    }

    private function refundAmount(string $reference, ?string $orderId, ?int $amount, bool $partial): RefundResponse
    {
        $ids = $this->trxIds($reference, $orderId);
        $payload = [
            'VirtualPosOrderId' => $ids['virtual'],
            'OtherTrxCode' => $ids['other'],
        ];
        if ($amount !== null) {
            $payload['Amount'] = MokaJson::amount($amount);
        } elseif ($partial) {
            throw new RefundException('Moka partial refund requires amount.');
        }
        $raw = $this->dealerPost('/PaymentDealer/DoCreateRefundRequest', $payload);
        if (!MokaJson::approved($raw)) {
            throw new RefundException(MokaJson::message($raw) ?: 'Moka refund failed.', MokaJson::sanitize($raw));
        }
        $data = MokaJson::data($raw);

        return new RefundResponse(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: MokaJson::stringOrNull($data['RefundRequestId'] ?? null) ?? ($ids['virtual'] !== '' ? $ids['virtual'] : $ids['other']),
            orderId: $ids['other'] !== '' ? $ids['other'] : null,
            authCode: null,
            rrn: null,
            resultCode: MokaJson::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: MokaJson::message($raw),
            raw: MokaJson::sanitize($raw),
        );
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    private function dealerPost(string $path, array $request): array
    {
        return $this->post($this->apiBase . $path, ['PaymentDealerRequest' => $request], 'PaymentDealerAuthentication');
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function post(string $url, array $body, string $authKey): array
    {
        $this->assertHttps($url);
        $payload = [
            $authKey => [
                'DealerCode' => $this->dealerCode,
                'Username' => $this->username,
                'Password' => $this->password,
                'CheckKey' => $this->hash->checkKey($this->dealerCode, $this->username, $this->password),
            ],
        ] + $body;

        try {
            $raw = $this->http->post($url, json_encode($payload, JSON_THROW_ON_ERROR), [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);
        } catch (GatewayException $e) {
            throw new GatewayException('Moka request failed.', $e->context(), previous: $e);
        }

        return MokaJson::decode($raw);
    }

    /**
     * @return array{virtual: string, other: string}
     */
    private function trxIds(string $reference, ?string $other): array
    {
        $reference = trim($reference);
        $other = trim((string) $other);
        if ($reference === '' && $other === '') {
            throw new GatewayException('Moka requires VirtualPosOrderId or OtherTrxCode.');
        }
        if (str_starts_with(strtoupper($reference), 'ORDER-')) {
            return ['virtual' => $reference, 'other' => $other];
        }
        if ($other !== '' && str_starts_with(strtoupper($other), 'ORDER-')) {
            return ['virtual' => $other, 'other' => $reference];
        }

        return ['virtual' => '', 'other' => $other !== '' ? $other : $reference];
    }

    /**
     * @param array<string, mixed>|null $buyer
     * @return array<string, string>
     */
    private function buyer(?array $buyer, ?string $email): array
    {
        return [
            'BuyerFullName' => (string) ($buyer['name'] ?? $buyer['BuyerFullName'] ?? ''),
            'BuyerGsmNumber' => (string) ($buyer['phone'] ?? $buyer['BuyerGsmNumber'] ?? ''),
            'BuyerEmail' => (string) ($email ?? $buyer['email'] ?? $buyer['BuyerEmail'] ?? ''),
            'BuyerAddress' => (string) ($buyer['address'] ?? $buyer['BuyerAddress'] ?? ''),
        ];
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function orderId(?string $primary, ?string $fallback, string $exception): string
    {
        $value = trim((string) ($primary ?: $fallback ?: ''));
        if ($value === '') {
            throw new $exception('Moka OtherTrxCode requires order.id.');
        }

        return $value;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function clientIp(?string $clientIp, string $exception): string
    {
        $ip = trim((string) ($clientIp ?: $this->config['client_ip'] ?? ''));
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new $exception('Moka ClientIP is required.');
        }

        return $ip;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function assertAmount(int $amount, string $exception): void
    {
        if ($amount <= 0) {
            throw new $exception('Moka amount must be greater than 0.');
        }
    }

    private function successUrl(): string
    {
        $url = trim((string) ($this->config['success_url'] ?? ''));
        if ($url === '') {
            throw new PaymentException('Moka pay() requires config success_url; otherwise use createThreeDForm() or createPaymentForm().');
        }

        return $url;
    }

    private function failureUrl(): string
    {
        return trim((string) ($this->config['error_url'] ?? $this->config['failure_url'] ?? $this->successUrl()));
    }

    private function redirectHtml(string $url): string
    {
        return '<script>location.href=' . json_encode($url, JSON_THROW_ON_ERROR) . ';</script>';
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

        throw new GatewayException('Moka config [' . $keys[0] . '] is required.');
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Moka endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Moka {$field} must use HTTPS.");
        }
    }
}
