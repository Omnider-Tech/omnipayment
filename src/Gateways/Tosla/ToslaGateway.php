<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Tosla;

use OmniPayment\Contracts\PaymentGatewayInterface;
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
use OmniPayment\Gateways\Tosla\Support\ToslaJson;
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
use OmniPayment\Support\Hash\ToslaHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class ToslaGateway implements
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
    SupportsQueryDetailed
{
    private HttpClient $http;

    private ToslaHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $clientId;

    private string $apiUser;

    private string $apiPass;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->clientId = $this->required('merchant_id', 'client_id', 'clientId');
        $this->apiUser = $this->required('username', 'api_user', 'apiUser');
        $this->apiPass = $this->required('password', 'api_pass', 'apiPass', 'secret_key');

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new ToslaHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'tosla';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Tosla pay().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Tosla amount must be greater than 0.');
        }

        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $request->amount));
            if (!$query->success) {
                throw new PaymentException($query->resultDetail ?: 'Tosla payment was not confirmed.', $query->raw);
            }

            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Paid,
                transactionId: ToslaJson::stringOrNull($query->transactions[0]['transactionid'] ?? null) ?? $orderId,
                orderId: $orderId,
                authCode: ToslaJson::stringOrNull($query->transactions[0]['authCode'] ?? null),
                rrn: ToslaJson::stringOrNull($query->transactions[0]['rrn'] ?? null),
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: $query->raw,
                installment: max(1, $request->installment),
            );
        }

        if ($request->card !== null) {
            $this->assertNonSecure();

            return $this->nonSecure($request, $orderId);
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        if ($successUrl === '') {
            throw new PaymentException('Tosla pay() requires config success_url; otherwise use createPaymentForm().');
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: (string) ($this->config['error_url'] ?? $successUrl),
            currency: $request->currency,
            clientIp: $request->clientIp,
        ));

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: null,
            orderId: $form->orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Tosla 3D Host form is ready; collection completes after callback verification.',
            raw: ['action' => $form->action, 'fields' => $form->fields, 'html' => $form->html, 'orderId' => $form->orderId],
            installment: max(1, $request->installment),
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Tosla preAuth().');
        }
        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $request->amount));

            return new PreAuthResponse(
                success: $query->success,
                status: $query->success ? TransactionStatus::Authorized : TransactionStatus::Failed,
                transactionId: ToslaJson::stringOrNull($query->transactions[0]['transactionid'] ?? null) ?? $orderId,
                orderId: $orderId,
                authCode: ToslaJson::stringOrNull($query->transactions[0]['authCode'] ?? null),
                rrn: ToslaJson::stringOrNull($query->transactions[0]['rrn'] ?? null),
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: $query->raw,
                installment: max(1, $request->installment),
            );
        }
        if ($request->card === null) {
            throw new PaymentException('Tosla preAuth() requires card or mpiTransactionId.');
        }
        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        if ($successUrl === '') {
            throw new PaymentException('Tosla preAuth() requires config success_url.');
        }
        $form = $this->startThreeD($orderId, $request->amount, $request->currency, $request->installment, $successUrl, true);
        $fields = [
            'ThreeDSessionId' => $form['session'],
            'CardHolderName' => (string) ($request->card->holderName ?? 'Card Holder'),
            'CardNo' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'ExpireDate' => ToslaJson::expireForm($request->card->expireMonth, $request->card->expireYear),
            'Cvv' => (string) ($request->card->cvv ?? ''),
        ];

        return new PreAuthResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: $form['session'],
            orderId: $orderId,
            authCode: null,
            rrn: null,
            resultCode: null,
            resultDetail: 'Tosla 3D pre-auth form is ready; authorization completes after callback verification.',
            raw: ['html' => $this->formBuilder->build($this->endpoint('three_d'), $fields, 'Tosla'), 'fields' => $fields],
            installment: max(1, $request->installment),
        );
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $orderId = trim($request->referenceTransactionId);
        if ($request->amount <= 0) {
            throw new CaptureException('Tosla capture amount must be greater than 0.');
        }
        $raw = $this->post('postAuth', [
            'orderId' => $orderId,
            'amount' => $request->amount,
        ]);
        $success = (int) ($raw['Code'] ?? -1) === 0;
        $response = new CaptureResponse(
            success: $success,
            status: $success ? TransactionStatus::Captured : TransactionStatus::Failed,
            transactionId: ToslaJson::stringOrNull($raw['TransactionId'] ?? null) ?? $orderId,
            orderId: ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: ToslaJson::stringOrNull($raw['AuthCode'] ?? null),
            rrn: ToslaJson::stringOrNull($raw['HostReferenceNumber'] ?? null),
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? $raw['BankResponseMessage'] ?? null),
            raw: $raw,
        );
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Tosla capture failed.', $raw);
        }

        return $response;
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Tosla payment form.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Tosla amount must be greater than 0.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $started = $this->startThreeD($orderId, $request->amount, $request->currency, 1, $request->successUrl, false);
        $action = rtrim($this->endpoint('host'), '/') . '/' . $started['session'];
        $html = '<script>location.href=' . json_encode($action, JSON_THROW_ON_ERROR) . ';</script>';

        return new PaymentFormResponse(
            action: $action,
            html: $html,
            fields: [],
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

            return $this->paymentFromQuery($query, $request->orderId);
        }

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
                transactionId: ToslaJson::stringOrNull($request->payload['TransactionId'] ?? null),
                orderId: $request->orderId,
                authCode: ToslaJson::stringOrNull($request->payload['AuthCode'] ?? null),
                rrn: ToslaJson::stringOrNull($request->payload['HostReferenceNumber'] ?? null),
                resultCode: ToslaJson::stringOrNull($request->payload['BankResponseCode'] ?? null),
                resultDetail: ToslaJson::stringOrNull($request->payload['BankResponseMessage'] ?? null),
                raw: $request->payload,
            );
        }

        $query = $this->query(new QueryRequest(orderId: $request->orderId, amount: $request->amount));

        return $this->paymentFromQuery($query, $request->orderId);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Tosla 3D form.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Tosla amount must be greater than 0.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $started = $this->startThreeD($orderId, $request->amount, $request->currency, $request->installment, $request->successUrl, false);
        $fields = [
            'ThreeDSessionId' => $started['session'],
            'CardHolderName' => (string) ($request->card->holderName ?? 'Card Holder'),
            'CardNo' => preg_replace('/\D+/', '', $request->card->number) ?? $request->card->number,
            'ExpireDate' => ToslaJson::expireForm($request->card->expireMonth, $request->card->expireYear),
            'Cvv' => (string) ($request->card->cvv ?? ''),
        ];

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: $this->endpoint('three_d'),
            paReq: null,
            md: $started['session'],
            verifyEnrollmentRequestId: $request->verifyEnrollmentRequestId ?: $orderId,
            html: $this->formBuilder->build($this->endpoint('three_d'), $fields, 'Tosla'),
            fields: $fields,
            raw: $started['raw'],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payload = $request->payload;
        $orderId = trim((string) ($payload['OrderId'] ?? $request->verifyEnrollmentRequestId));
        if ($orderId !== '' && $orderId !== $request->verifyEnrollmentRequestId) {
            throw new VerificationException('Tosla callback OrderId does not match.', $payload);
        }
        $expected = $this->hash->callback($payload, $this->apiPass, $this->clientId, $this->apiUser);
        if (!$this->hash->verify((string) ($payload['Hash'] ?? ''), $expected)) {
            throw new VerificationException('Tosla callback hash is invalid.', $payload);
        }
        $success = (string) ($payload['MdStatus'] ?? '') === '1'
            && (string) ($payload['BankResponseCode'] ?? '') === '00';

        return new VerifyResponse(
            success: $success,
            status: $success ? 'authenticated' : 'failed',
            mdStatus: ToslaJson::stringOrNull($payload['MdStatus'] ?? null),
            eci: null,
            cavv: null,
            mpiTransactionId: $success ? $request->verifyEnrollmentRequestId : null,
            raw: $payload,
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = trim((string) ($request->orderId ?? $request->transactionId));
        if ($orderId === '') {
            throw new QueryException('orderId is required for Tosla query.');
        }
        $raw = $this->post('inquiry', ['orderId' => $orderId]);
        $success = (int) ($raw['Code'] ?? -1) === 0 && (string) ($raw['BankResponseCode'] ?? '') === '00';
        $amount = isset($raw['Amount']) && is_numeric($raw['Amount']) ? (int) $raw['Amount'] : null;
        if ($success && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('Tosla query amount does not match.', $raw);
        }

        return new QueryResponse(
            success: $success,
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['BankResponseMessage'] ?? $raw['Message'] ?? null),
            transactions: $success ? [[
                'orderId' => ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
                'transactionid' => ToslaJson::stringOrNull($raw['TransactionId'] ?? null),
                'authCode' => ToslaJson::stringOrNull($raw['AuthCode'] ?? null),
                'rrn' => ToslaJson::stringOrNull($raw['HostReferenceNumber'] ?? null),
                'amount' => $amount,
                'remainingAmount' => $amount,
            ]] : [],
            raw: $raw,
            pending: false,
            status: $success ? 'paid' : 'failed',
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = trim((string) ($request->orderId ?: $request->referenceTransactionId));
        $amount = $request->amount;
        if ($amount === null) {
            $query = $this->query(new QueryRequest(orderId: $orderId));
            $amount = is_int($query->transactions[0]['amount'] ?? null) ? $query->transactions[0]['amount'] : null;
        }
        if ($amount === null || $amount <= 0) {
            throw new RefundException('Tosla refund amount must be greater than 0.');
        }

        return $this->refundAmount($orderId, $amount, RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = trim((string) ($request->orderId ?: $request->referenceTransactionId));
        if ($request->amount <= 0) {
            throw new RefundException('Tosla refund amount must be greater than 0.');
        }

        return $this->refundAmount($orderId, $request->amount, PartialRefundResponse::class);
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for Tosla queryDetailed.');
        }

        $raw = $this->post('history', ['orderId' => $orderId]);
        $rows = $this->historyRows($raw);
        $saleAmount = null;
        $refundTotal = 0;
        $refunds = [];
        $status = ((int) ($raw['Code'] ?? -1) === 0) ? 'paid' : 'failed';

        foreach ($rows as $row) {
            $type = strtoupper((string) ($row['Type'] ?? $row['TransactionType'] ?? $row['ProcessType'] ?? ''));
            $amount = isset($row['Amount']) && is_numeric($row['Amount']) ? (int) $row['Amount'] : null;
            if (in_array($type, ['REFUND', 'IADE', 'CREDIT'], true)) {
                $refundTotal += $amount ?? 0;
                $refunds[] = [
                    'referenceNumber' => ToslaJson::stringOrNull($row['TransactionId'] ?? $row['HostReferenceNumber'] ?? null) ?? $orderId,
                    'amount' => $amount,
                    'transactionDate' => ToslaJson::stringOrNull($row['TransactionDate'] ?? $row['Date'] ?? null),
                ];
                continue;
            }
            if (in_array($type, ['VOID', 'CANCEL', 'IPTAL'], true)) {
                $status = 'cancelled';
                continue;
            }
            if ($saleAmount === null && $amount !== null) {
                $saleAmount = $amount;
            }
        }

        if ($refundTotal > 0 && $status === 'paid') {
            $status = 'refunded';
        }
        if ($saleAmount === null && isset($raw['Amount']) && is_numeric($raw['Amount'])) {
            $saleAmount = (int) $raw['Amount'];
        }

        $success = (int) ($raw['Code'] ?? -1) === 0 || $rows !== [];
        if (!$success) {
            throw new QueryException(ToslaJson::stringOrNull($raw['Message'] ?? null) ?: 'Tosla order history failed.', $raw);
        }

        return new QueryDetailedResponse(
            success: $status !== 'failed',
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? $raw['BankResponseMessage'] ?? null),
            orderId: ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            status: $status,
            transactionAmount: $saleAmount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $saleAmount !== null ? $saleAmount - $refundTotal : null,
            refunds: $refunds,
            raw: $raw,
            pending: false,
        );
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        if ($request->amount <= 0) {
            throw new PaymentException('Tosla installment query amount must be greater than 0.');
        }

        $raw = $this->post('GetInstallmentOptions', ['amount' => $request->amount]);
        $options = is_array($raw['InstallmentOptions'] ?? null) ? $raw['InstallmentOptions'] : [];
        $wanted = max(1, $request->installment);
        $vftAmount = null;
        foreach ($options as $row) {
            if (!is_array($row)) {
                continue;
            }
            $count = (int) ($row['Installment'] ?? 0);
            if ($count === $wanted || ($wanted === 1 && $count === 0)) {
                $vftAmount = isset($row['Amount']) && is_numeric($row['Amount']) ? (int) $row['Amount'] : null;
                break;
            }
        }

        $success = (int) ($raw['Code'] ?? -1) === 0 || $options !== [];

        return new InstallmentQueryResponse(
            success: $success,
            installment: $wanted,
            amount: $request->amount,
            vftAmount: $vftAmount,
            currency: $request->currency,
            transactionId: null,
            resultCode: ToslaJson::stringOrNull($raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? null),
            raw: $raw,
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = trim($request->referenceTransactionId);
        $raw = $this->post('void', ['orderId' => $orderId]);
        $success = (int) ($raw['Code'] ?? -1) === 0;
        $response = new CancelResponse(
            success: $success,
            status: $success ? TransactionStatus::Cancelled : TransactionStatus::Failed,
            transactionId: ToslaJson::stringOrNull($raw['TransactionId'] ?? null) ?? $orderId,
            orderId: ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: ToslaJson::stringOrNull($raw['AuthCode'] ?? null),
            rrn: ToslaJson::stringOrNull($raw['HostReferenceNumber'] ?? null),
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? null),
            raw: $raw,
        );
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Tosla cancel failed.', $raw);
        }

        return $response;
    }

    private function nonSecure(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $card = $request->card;
        if ($card === null) {
            throw new PaymentException('Tosla non-secure sale requires card.');
        }
        $raw = $this->post('Payment', [
            'orderId' => $orderId,
            'amount' => $request->amount,
            'currency' => ToslaJson::currency($request->currency),
            'installmentCount' => ToslaJson::installment($request->installment),
            'cardHolderName' => (string) ($card->holderName ?? 'Card Holder'),
            'cardNo' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'expireDate' => ToslaJson::expireApi($card->expireMonth, $card->expireYear),
            'cvv' => (string) ($card->cvv ?? ''),
        ]);
        $success = (string) ($raw['BankResponseCode'] ?? '') === '00';
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ToslaJson::stringOrNull($raw['TransactionId'] ?? null) ?? $orderId,
            orderId: ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: ToslaJson::stringOrNull($raw['AuthCode'] ?? null),
            rrn: ToslaJson::stringOrNull($raw['HostReferenceNumber'] ?? null),
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? $raw['BankResponseMessage'] ?? null),
            raw: $raw,
            installment: max(1, $request->installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Tosla non-secure sale failed.', $raw);
        }

        return $response;
    }

    /**
     * @return array{session: string, raw: array<string, mixed>}
     */
    private function startThreeD(string $orderId, int $amount, string $currency, int $installment, string $callbackUrl, bool $preAuth): array
    {
        $raw = $this->post($preAuth ? 'threeDPreAuth' : 'threeDPayment', [
            'callbackUrl' => $callbackUrl,
            'orderId' => $orderId,
            'amount' => $amount,
            'currency' => ToslaJson::currency($currency),
            'installmentCount' => ToslaJson::installment($installment),
        ]);
        $session = ToslaJson::stringOrNull($raw['ThreeDSessionId'] ?? null);
        if ((int) ($raw['Code'] ?? -1) !== 0 || $session === null) {
            throw new PaymentException(ToslaJson::stringOrNull($raw['Message'] ?? null) ?: 'Tosla 3D session failed.', $raw);
        }

        return ['session' => $session, 'raw' => $raw];
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $class
     * @return T
     */
    private function refundAmount(string $orderId, int $amount, string $class): RefundResponse
    {
        $raw = $this->post('refund', [
            'orderId' => $orderId,
            'amount' => $amount,
        ]);
        $success = (int) ($raw['Code'] ?? -1) === 0;
        $response = new $class(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: ToslaJson::stringOrNull($raw['TransactionId'] ?? null) ?? $orderId,
            orderId: ToslaJson::stringOrNull($raw['OrderId'] ?? null) ?? $orderId,
            authCode: ToslaJson::stringOrNull($raw['AuthCode'] ?? null),
            rrn: ToslaJson::stringOrNull($raw['HostReferenceNumber'] ?? null),
            resultCode: ToslaJson::stringOrNull($raw['BankResponseCode'] ?? $raw['Code'] ?? null),
            resultDetail: ToslaJson::stringOrNull($raw['Message'] ?? null),
            raw: $raw,
        );
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Tosla refund failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function post(string $path, array $fields): array
    {
        $rnd = ToslaJson::rnd();
        $timeSpan = ToslaJson::timeSpan();
        $payload = $fields + [
            'clientId' => $this->clientId,
            'apiUser' => $this->apiUser,
            'rnd' => $rnd,
            'timeSpan' => $timeSpan,
            'hash' => $this->hash->request($this->apiPass, $this->clientId, $this->apiUser, $rnd, $timeSpan),
        ];

        return $this->http->postJson(rtrim($this->endpoint('api'), '/') . '/' . $path, $payload);
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private function historyRows(array $raw): array
    {
        $list = $raw['Transactions'] ?? $raw['TransactionList'] ?? $raw['History'] ?? [];
        if (!is_array($list)) {
            return [];
        }
        if (isset($list['TransactionId']) || isset($list['Amount']) || isset($list['Type'])) {
            return [$list];
        }

        $rows = [];
        foreach ($list as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function paymentFromQuery(QueryResponse $query, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: $query->success,
            status: $query->success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ToslaJson::stringOrNull($query->transactions[0]['transactionid'] ?? null) ?? $orderId,
            orderId: $orderId,
            authCode: ToslaJson::stringOrNull($query->transactions[0]['authCode'] ?? null),
            rrn: ToslaJson::stringOrNull($query->transactions[0]['rrn'] ?? null),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $query->raw,
        );
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));
        if ($apiBase !== '') {
            $base = rtrim($apiBase, '/');
            $endpoints['api'] = $base;
            $endpoints['three_d'] = $base . '/ProcessCardForm';
            $endpoints['host'] = $base . '/threeDSecure';
        }
        foreach (['api', 'three_d', 'host'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function endpoint(string $key): string
    {
        return (string) ($this->endpoints[$key] ?? '');
    }

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('Tosla config [' . $keys[0] . '] is required.');
    }

    private function assertNonSecure(): void
    {
        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('Tosla non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Tosla endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Tosla {$field} must use HTTPS.");
        }
    }
}
