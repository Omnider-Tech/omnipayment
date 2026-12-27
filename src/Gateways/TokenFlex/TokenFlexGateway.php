<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\TokenFlex;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsOtp;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsSettlementQuery;
use OmniPayment\Contracts\SupportsTokenFlexServices;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\SettlementException;
use OmniPayment\Gateways\TokenFlex\Requests\AmountRequest;
use OmniPayment\Gateways\TokenFlex\Requests\BatchRequest;
use OmniPayment\Gateways\TokenFlex\Requests\CorrectionRequest;
use OmniPayment\Gateways\TokenFlex\Requests\OtpRequest;
use OmniPayment\Gateways\TokenFlex\Requests\ReportRequest;
use OmniPayment\Gateways\TokenFlex\Requests\SalesRequest;
use OmniPayment\Gateways\TokenFlex\Requests\StatusRequest;
use OmniPayment\Gateways\TokenFlex\Responses\OasResponse;
use OmniPayment\Gateways\TokenFlex\Support\TokenFlexJson;
use OmniPayment\Gateways\TokenFlex\Support\TokenFlexMedia;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\OpenBatchResponse;
use OmniPayment\Models\Response\OtpResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\SettlementDetailResponse;
use OmniPayment\Models\Response\SettlementResponse;
use OmniPayment\Models\Response\SettlementTotal;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Http\HttpClient;

final class TokenFlexGateway implements PaymentGatewayInterface, SupportsQuery, SupportsOtp, SupportsCapture, SupportsCancel, SupportsRefund, SupportsPartialRefund, SupportsSettlementQuery, SupportsTokenFlexServices
{
    private const STATUS_IN_PROGRESS = 0;
    private const STATUS_WAITING_INQUIRY = 1;
    private const STATUS_WAITING_CONFIRMATION = 2;
    private const STATUS_SUCCEEDED = 3;
    private const STATUS_ROLLBACKED = 4;
    private const STATUS_REJECTED = 5;
    private const STATUS_VOIDED = 6;
    private const STATUS_WAITING_OTP = 7;

    private HttpClient $http;

    private HttpClient $oisHttp;

    /** @var array<string, string> */
    private array $endpoints;

    private int $merchantNo;

    private int $terminalNo;

    private int $serviceId;

    private string $username;

    private string $password;

    private string $oisUsername;

    private string $oisPassword;

    private ?string $oisToken = null;

    private int $oisTokenExpiresAt = 0;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        foreach (['merchant_no', 'terminal_no', 'username', 'password', 'ois_username', 'ois_password'] as $required) {
            if (!isset($this->config[$required]) || trim((string) $this->config[$required]) === '') {
                throw new GatewayException("TokenFlex config [{$required}] is required.");
            }
        }

        $this->merchantNo = (int) $this->config['merchant_no'];
        $this->terminalNo = (int) $this->config['terminal_no'];
        if ($this->merchantNo < 1 || $this->terminalNo < 1) {
            throw new GatewayException('TokenFlex merchant_no and terminal_no must be positive integers.');
        }

        $this->serviceId = (int) ($this->config['service_id'] ?? 7000);
        if ($this->serviceId < 1) {
            $this->serviceId = 7000;
        }

        $this->username = trim((string) $this->config['username']);
        $this->password = (string) $this->config['password'];
        $this->oisUsername = trim((string) $this->config['ois_username']);
        $this->oisPassword = (string) $this->config['ois_password'];

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 45),
        ]);
        $this->oisHttp = new HttpClient($options + [
            'timeout' => (float) ($this->config['ois_timeout'] ?? 120),
        ]);
    }

    public function name(): string
    {
        return 'tokenflex';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('TokenFlex payments support TRY only.');
        }

        if ($request->amount <= 0) {
            throw new PaymentException('TokenFlex amount must be greater than 0.');
        }

        $referenceId = $this->referenceId($request->order?->id, $request->transactionId, PaymentException::class);
        $media = TokenFlexMedia::resolve($request);
        $withConfirm = !empty($this->config['sales_with_confirm']);
        if ($withConfirm && ($media['type'] < 1 || $media['type'] > 4)) {
            throw new PaymentException('TokenFlex SalesWithConfirm supports SalesMediaType 1-4 only.');
        }

        $payload = SalesRequest::payload(
            $referenceId,
            $this->merchantNo,
            $this->terminalNo,
            $this->serviceId,
            $request->amount,
            $media['type'],
            $media['data'],
            trim((string) ($this->config['cashier_info'] ?? '')) ?: null,
            $request->applicationId,
            $request->useStoredCard,
            $request->balanceTransferId,
            $withConfirm,
        );

        $method = $withConfirm ? 'SalesWithConfirm' : 'Sales';
        $raw = $this->oasOrNull($method, $payload);
        if ($raw === null) {
            $raw = $this->recoverSales($referenceId, $payload, $method, $withConfirm);
        }

        $response = new OasResponse($raw);
        if (!$response->salesSucceeded()) {
            throw new PaymentException(
                $response->message() ?: 'TokenFlex sale failed.',
                $response->sanitized(),
            );
        }

        $data = $response->data();
        $otpRequired = !$withConfirm && TokenFlexJson::flag($data['OtpRequired'] ?? false);
        $status = $withConfirm ? TransactionStatus::Paid : TransactionStatus::Pending;

        return new PaymentResponse(
            success: true,
            status: $status,
            transactionId: TokenFlexJson::stringOrNull($data['TransactionId'] ?? null) ?? (string) $referenceId,
            orderId: (string) $referenceId,
            authCode: TokenFlexJson::stringOrNull($data['TransactionApprovalCode'] ?? null),
            rrn: null,
            resultCode: TokenFlexJson::code($raw),
            resultDetail: TokenFlexJson::message($raw) ?: ($otpRequired ? 'OTP required.' : 'TokenFlex provision created.'),
            raw: TokenFlexJson::sanitize($raw) + [
                'referenceId' => $referenceId,
                'otpRequired' => $otpRequired,
                'amount' => $request->amount,
            ],
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $referenceId = $this->referenceId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->oas('GetSaleStatus', StatusRequest::payload($referenceId, $this->merchantNo, $this->terminalNo), QueryException::class);
        if (!TokenFlexJson::oasSucceeded($raw) || TokenFlexJson::data($raw) === []) {
            throw new QueryException(
                TokenFlexJson::message($raw) ?: 'TokenFlex sale status could not be read.',
                TokenFlexJson::sanitize($raw),
            );
        }

        $data = TokenFlexJson::data($raw);
        $saleStatus = (int) ($data['Status'] ?? -1);
        $mapped = $this->mapSaleStatus($saleStatus);
        $amount = isset($data['TransactionAmount']) ? (int) round((float) $data['TransactionAmount']) : null;

        return new QueryResponse(
            success: $saleStatus === self::STATUS_SUCCEEDED,
            resultCode: (string) $saleStatus,
            resultDetail: $mapped->value,
            transactions: [[
                'referenceId' => $referenceId,
                'status' => $saleStatus,
                'amount' => $amount,
            ]],
            raw: TokenFlexJson::sanitize($raw),
            pending: in_array($saleStatus, [
                self::STATUS_IN_PROGRESS,
                self::STATUS_WAITING_INQUIRY,
                self::STATUS_WAITING_CONFIRMATION,
                self::STATUS_WAITING_OTP,
            ], true),
            status: $mapped->value,
        );
    }

    public function verifyOtp(VerifyOtpRequest $request): OtpResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, null, PaymentException::class);
        $otp = trim($request->otpCode);
        if ($otp === '') {
            throw new PaymentException('TokenFlex otpCode is required.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('TokenFlex VerifyOtp amount must be greater than 0.');
        }

        $raw = $this->oasOrNull('VerifyOtp', OtpRequest::verify(
            $referenceId,
            $this->merchantNo,
            $this->terminalNo,
            $request->amount,
            $otp,
        ));

        if ($raw === null) {
            $status = $this->saleStatusOrNull($referenceId);
            if ($status === self::STATUS_WAITING_CONFIRMATION || $status === self::STATUS_SUCCEEDED) {
                return new OtpResponse(true, '1', 'OTP already verified.', ['saleStatus' => $status]);
            }

            throw new PaymentException('TokenFlex OTP verification result is uncertain. Query GetSaleStatus.');
        }

        if (!TokenFlexJson::oasSucceeded($raw)) {
            throw new PaymentException(
                TokenFlexJson::message($raw) ?: 'TokenFlex OTP verification failed.',
                TokenFlexJson::sanitize($raw),
            );
        }

        return new OtpResponse(true, TokenFlexJson::code($raw) ?? '1', TokenFlexJson::message($raw), TokenFlexJson::sanitize($raw));
    }

    public function resendOtp(ResendOtpRequest $request): OtpResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, null, PaymentException::class);
        $payload = StatusRequest::payload($referenceId, $this->merchantNo, $this->terminalNo);
        $raw = $this->oasOrNull('ReSendOtp', $payload);
        if ($raw === null) {
            $status = $this->saleStatusOrNull($referenceId);
            if ($status === self::STATUS_WAITING_OTP) {
                $raw = $this->oasOrNull('ReSendOtp', $payload);
            }
        }

        if ($raw === null || !TokenFlexJson::oasSucceeded($raw)) {
            throw new PaymentException(
                is_array($raw) ? (TokenFlexJson::message($raw) ?: 'TokenFlex OTP could not be resent.') : 'TokenFlex OTP resend result is uncertain. Query GetSaleStatus.',
                is_array($raw) ? TokenFlexJson::sanitize($raw) : [],
            );
        }

        return new OtpResponse(true, TokenFlexJson::code($raw) ?? '1', TokenFlexJson::message($raw), TokenFlexJson::sanitize($raw));
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, $request->transactionId, CaptureException::class);
        if ($request->amount <= 0) {
            throw new CaptureException('TokenFlex capture amount must be greater than 0.');
        }

        $status = $this->requireSaleStatus($referenceId, CaptureException::class);
        if ($status['status'] === self::STATUS_SUCCEEDED) {
            return $this->captureSuccess($referenceId, $request->amount, $status['raw'] + ['saleStatus' => $status['status']]);
        }
        if ($status['status'] !== self::STATUS_WAITING_CONFIRMATION) {
            throw new CaptureException('TokenFlex confirm requires a waiting provision.', $status['raw']);
        }
        if ($status['amount'] > 0 && $request->amount > $status['amount']) {
            throw new CaptureException('TokenFlex confirm amount cannot exceed the provision amount.', $status['raw']);
        }

        $payload = AmountRequest::payload($referenceId, $this->merchantNo, $this->terminalNo, $request->amount);
        $raw = $this->oasOrNull('Confirm', $payload);
        if ($raw === null) {
            $saleStatus = $this->saleStatusOrNull($referenceId);
            if ($saleStatus === self::STATUS_SUCCEEDED) {
                return $this->captureSuccess($referenceId, $request->amount, ['saleStatus' => $saleStatus]);
            }
            if ($saleStatus === self::STATUS_WAITING_CONFIRMATION) {
                $raw = $this->oasOrNull('Confirm', $payload);
            }
        }

        if ($raw !== null && TokenFlexJson::oasSucceeded($raw)) {
            return $this->captureSuccess($referenceId, $request->amount, TokenFlexJson::sanitize($raw));
        }

        $saleStatus = $this->saleStatusOrNull($referenceId);
        if ($saleStatus === self::STATUS_SUCCEEDED) {
            return $this->captureSuccess($referenceId, $request->amount, ['saleStatus' => $saleStatus]);
        }

        throw new CaptureException(
            is_array($raw) ? (TokenFlexJson::message($raw) ?: 'TokenFlex confirm failed.') : 'TokenFlex confirm result is uncertain.',
            is_array($raw) ? TokenFlexJson::sanitize($raw) : ['saleStatus' => $saleStatus],
        );
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, $request->transactionId, CancelException::class);
        $status = $this->requireSaleStatus($referenceId, CancelException::class);
        if ($status['status'] === self::STATUS_ROLLBACKED) {
            return $this->cancelSuccess($referenceId, '4', 'TokenFlex provision already rolled back.', $status['raw']);
        }

        if (!in_array($status['status'], [self::STATUS_WAITING_OTP, self::STATUS_WAITING_CONFIRMATION, self::STATUS_WAITING_INQUIRY], true)) {
            throw new CancelException('TokenFlex cancel is only available before Confirm.', $status['raw']);
        }

        $payload = AmountRequest::payload($referenceId, $this->merchantNo, $this->terminalNo, $status['amount']);
        $raw = $this->oasOrNull('Rollback', $payload);
        if ($raw === null) {
            $saleStatus = $this->saleStatusOrNull($referenceId);
            if ($saleStatus === self::STATUS_ROLLBACKED) {
                return $this->cancelSuccess($referenceId, '4', 'TokenFlex provision rolled back.', ['saleStatus' => $saleStatus]);
            }
            if (in_array($saleStatus, [self::STATUS_WAITING_OTP, self::STATUS_WAITING_CONFIRMATION, self::STATUS_WAITING_INQUIRY], true)) {
                $raw = $this->oasOrNull('Rollback', $payload);
            }
        }

        if ($raw !== null && TokenFlexJson::oasSucceeded($raw)) {
            return $this->cancelSuccess($referenceId, TokenFlexJson::code($raw) ?? '1', TokenFlexJson::message($raw), TokenFlexJson::sanitize($raw));
        }

        $saleStatus = $this->saleStatusOrNull($referenceId);
        if ($saleStatus === self::STATUS_ROLLBACKED) {
            return $this->cancelSuccess($referenceId, '4', 'TokenFlex provision rolled back.', ['saleStatus' => $saleStatus]);
        }

        throw new CancelException(
            is_array($raw) ? (TokenFlexJson::message($raw) ?: 'TokenFlex rollback failed.') : 'TokenFlex rollback result is uncertain.',
            is_array($raw) ? TokenFlexJson::sanitize($raw) : ['saleStatus' => $saleStatus],
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, $request->transactionId ?? $request->orderId, RefundException::class);
        $status = $this->requireSaleStatus($referenceId, RefundException::class);
        $amount = $request->amount ?? $status['amount'];
        if ($amount <= 0) {
            throw new RefundException('TokenFlex refund amount must be greater than 0.');
        }

        if (in_array($status['status'], [self::STATUS_WAITING_OTP, self::STATUS_WAITING_CONFIRMATION], true)) {
            throw new RefundException('TokenFlex refund before Confirm must use cancel().', $status['raw']);
        }

        if ($status['status'] === self::STATUS_VOIDED) {
            return $this->refundSuccess($referenceId, '6', 'TokenFlex sale already voided.', $status['raw']);
        }

        if ($status['status'] !== self::STATUS_SUCCEEDED) {
            throw new RefundException('TokenFlex refund requires a confirmed sale.', $status['raw']);
        }

        if ($amount > $status['amount']) {
            throw new RefundException('TokenFlex refund amount cannot exceed the confirmed amount.');
        }

        if ($amount < $status['amount']) {
            return $this->oisRefund($referenceId, $amount, true);
        }

        $payload = AmountRequest::payload($referenceId, $this->merchantNo, $this->terminalNo, $amount);
        $void = $this->oasOrNull('Void', $payload);
        if ($void === null) {
            $saleStatus = $this->saleStatusOrNull($referenceId);
            if ($saleStatus === self::STATUS_VOIDED) {
                return $this->refundSuccess($referenceId, '6', 'TokenFlex sale voided.', ['saleStatus' => $saleStatus]);
            }
            if ($saleStatus === self::STATUS_SUCCEEDED) {
                $void = $this->oasOrNull('Void', $payload);
            }
        }

        if ($void !== null && TokenFlexJson::oasSucceeded($void)) {
            return $this->refundSuccess($referenceId, TokenFlexJson::code($void) ?? '1', TokenFlexJson::message($void), TokenFlexJson::sanitize($void));
        }

        $saleStatus = $this->saleStatusOrNull($referenceId);
        if ($saleStatus === self::STATUS_VOIDED) {
            return $this->refundSuccess($referenceId, '6', 'TokenFlex sale voided.', ['saleStatus' => $saleStatus]);
        }

        $code = is_array($void) ? TokenFlexJson::code($void) : null;
        if (in_array($code, ['202', '191'], true)) {
            return $this->oisRefund($referenceId, $amount, false);
        }

        throw new RefundException(
            is_array($void) ? (TokenFlexJson::message($void) ?: 'TokenFlex void failed.') : 'TokenFlex void result is uncertain. Query GetSaleStatus.',
            is_array($void) ? TokenFlexJson::sanitize($void) : ['saleStatus' => $saleStatus],
        );
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $referenceId = $this->referenceId($request->referenceTransactionId, $request->transactionId ?? $request->orderId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('TokenFlex partial refund amount must be greater than 0.');
        }

        $status = $this->requireSaleStatus($referenceId, RefundException::class);
        if ($status['status'] !== self::STATUS_SUCCEEDED) {
            throw new RefundException('TokenFlex partial refund requires a confirmed sale.', $status['raw']);
        }
        if ($request->amount > $status['amount']) {
            throw new RefundException('TokenFlex partial refund amount cannot exceed the confirmed amount.', $status['raw']);
        }

        $refund = $this->oisRefund($referenceId, $request->amount, true);

        return new PartialRefundResponse(
            success: $refund->success,
            status: $refund->status,
            transactionId: $refund->transactionId,
            orderId: $refund->orderId,
            authCode: $refund->authCode,
            rrn: $refund->rrn,
            resultCode: $refund->resultCode,
            resultDetail: $refund->resultDetail,
            raw: $refund->raw,
        );
    }

    public function settlement(SettlementRequest $request): SettlementResponse
    {
        $transactions = $this->transactionsForRange($request->startDate, $request->endDate);
        $count = 0;
        $amount = 0;
        foreach ($transactions as $row) {
            if (!is_array($row)) {
                continue;
            }
            $count++;
            if (($row['Voided'] ?? false) === true) {
                continue;
            }
            if (isset($row['Status']) && (int) $row['Status'] !== self::STATUS_SUCCEEDED) {
                continue;
            }
            $amount += (int) round((float) ($row['TransactionAmount'] ?? 0));
        }

        return new SettlementResponse(
            success: true,
            resultCode: '1',
            resultDetail: 'TokenFlex settlement summary.',
            totalCount: $count,
            totals: [new SettlementTotal('sale', $count, $amount, 'TRY')],
            raw: ['transactions' => TokenFlexJson::sanitize(['Data' => $transactions])['Data'] ?? $transactions],
        );
    }

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse
    {
        $transactions = [];
        foreach ($this->transactionsForRange($request->startDate, $request->endDate) as $row) {
            if (is_array($row)) {
                $transactions[] = TokenFlexJson::sanitize($row);
            }
        }

        $pageIndex = max(1, $request->pageIndex);
        $pageSize = max(1, $request->pageSize);
        $offset = ($pageIndex - 1) * $pageSize;

        return new SettlementDetailResponse(
            success: true,
            resultCode: '1',
            resultDetail: 'TokenFlex settlement detail.',
            pageIndex: $pageIndex,
            pageSize: $pageSize,
            totalItemCount: count($transactions),
            transactions: array_slice($transactions, $offset, $pageSize),
            raw: ['transactions' => $transactions],
        );
    }

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse
    {
        $raw = $this->oas('GetWaitingBatches', BatchRequest::merchant($this->merchantNo, $this->terminalNo), SettlementException::class);
        if (!TokenFlexJson::oasSucceeded($raw)) {
            throw new SettlementException(
                TokenFlexJson::message($raw) ?: 'TokenFlex waiting batches could not be read.',
                TokenFlexJson::sanitize($raw),
            );
        }

        $batches = TokenFlexJson::dataList($raw);
        $first = $batches[0] ?? null;

        return new OpenBatchResponse(
            success: true,
            resultCode: '1',
            resultDetail: 'TokenFlex waiting batches.',
            terminalId: (string) $this->terminalNo,
            batchNo: $first !== null ? (string) $first : null,
            totalCount: count($batches),
            totals: [],
            raw: TokenFlexJson::sanitize($raw) + ['batches' => $batches],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array
    {
        $oasUrl = rtrim($this->endpoints['oas'], '/') . '/api/home/info';
        $oisRoot = preg_replace('#/api/v1$#', '', rtrim($this->endpoints['ois'], '/')) ?: $this->endpoints['ois'];
        $oisUrl = rtrim((string) $oisRoot, '/') . '/hc';
        $this->assertHttps($oasUrl);
        $this->assertHttps($oisUrl);

        try {
            $oas = $this->http->request('GET', $oasUrl, '', ['Accept' => 'application/json, text/plain, */*']);
            $ois = $this->oisHttp->request('GET', $oisUrl, '', ['Accept' => 'application/json, text/plain, */*']);
        } catch (GatewayException $e) {
            throw new GatewayException('TokenFlex health check failed: ' . $e->getMessage(), $e->context());
        }

        return [
            'oas' => $this->decodeHealth($oas),
            'ois' => $this->decodeHealth($ois),
        ];
    }

    public function eod(int $batchNo): array
    {
        if ($batchNo < 1) {
            throw new SettlementException('TokenFlex BatchNo must be a positive integer.');
        }

        $raw = $this->oas('Eod', BatchRequest::withBatch($this->merchantNo, $this->terminalNo, $batchNo), SettlementException::class);
        if (!TokenFlexJson::oasSucceeded($raw)) {
            throw new SettlementException(
                TokenFlexJson::message($raw) ?: 'TokenFlex end of day failed.',
                TokenFlexJson::sanitize($raw),
            );
        }

        return TokenFlexJson::sanitize($raw);
    }

    public function batchSummary(int $batchNo): array
    {
        return $this->batchQuery('GetBatchTransactionCountAndTotalAmount', $batchNo);
    }

    public function batchTransactions(int $batchNo): array
    {
        return $this->batchQuery('GetBatchTransactions', $batchNo);
    }

    public function transactionsByDate(string $date, ?int $filterMerchantNo = null, ?int $filterTerminalNo = null): array
    {
        $this->assertDate($date, 'date');

        return $this->report('GetTransactionsByDate', ReportRequest::byDate(
            $this->merchantNo,
            $this->terminalNo,
            $date,
            $filterMerchantNo,
            $filterTerminalNo,
        ));
    }

    public function allTransactionsByDateRange(string $startDate, string $endDate): array
    {
        $this->assertDateRange($startDate, $endDate, 30);

        return $this->report('GetAllTransactionsByDateRange', ReportRequest::byRange(
            $this->merchantNo,
            $this->terminalNo,
            $startDate,
            $endDate,
        ));
    }

    public function nonApplicationTransactions(
        string $startDate,
        string $endDate,
        int $filterMerchantNo,
        ?int $filterTerminalNo = null,
    ): array {
        $this->assertDateRange($startDate, $endDate, 7);
        if ($filterMerchantNo < 1) {
            throw new QueryException('TokenFlex FilterMerchantNo is required for non-application transactions.');
        }

        return $this->report('GetNonApplicationTransactionsByDateRange', ReportRequest::nonApplication(
            $this->merchantNo,
            $this->terminalNo,
            $startDate,
            $endDate,
            $filterMerchantNo,
            $filterTerminalNo,
        ));
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function oas(string $method, array $payload, string $exception): array
    {
        $raw = $this->oasOrNull($method, $payload);
        if ($raw === null) {
            throw new $exception('TokenFlex OAS response is unreadable; the result is uncertain.');
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    private function oasOrNull(string $method, array $payload): ?array
    {
        $url = rtrim($this->endpoints['oas'], '/') . '/api/Transaction/' . $method;
        $this->assertHttps($url);

        try {
            $raw = $this->http->post($url, json_encode($payload, JSON_THROW_ON_ERROR), [
                'Username' => $this->username,
                'Password' => $this->password,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);
        } catch (GatewayException) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function recoverSales(int $referenceId, array $payload, string $method, bool $withConfirm): array
    {
        $attempts = max(1, (int) ($this->config['status_poll_attempts'] ?? 3));
        for ($i = 0; $i < $attempts; $i++) {
            $status = $this->saleStatusOrNull($referenceId);
            if ($status === self::STATUS_WAITING_OTP) {
                return [
                    'Status' => 1,
                    'Data' => ['IsSuccess' => true, 'OtpRequired' => true],
                ];
            }
            if ($status === self::STATUS_WAITING_CONFIRMATION && !$withConfirm) {
                return [
                    'Status' => 1,
                    'Data' => ['IsSuccess' => true, 'OtpRequired' => false],
                ];
            }
            if ($status === self::STATUS_SUCCEEDED) {
                return [
                    'Status' => 1,
                    'Data' => ['IsSuccess' => true, 'OtpRequired' => false],
                ];
            }
            if ($status === self::STATUS_ROLLBACKED || $status === self::STATUS_REJECTED) {
                throw new PaymentException('TokenFlex sale was rolled back or rejected.', ['saleStatus' => $status]);
            }
            if ($status === null) {
                $retry = $this->oasOrNull($method, $payload);
                if ($retry !== null) {
                    return $retry;
                }
            }
            if (in_array($status, [self::STATUS_IN_PROGRESS, self::STATUS_WAITING_INQUIRY], true) && $i < $attempts - 1) {
                $this->pollDelay();
            }
        }

        throw new PaymentException('TokenFlex sale result is uncertain. Query GetSaleStatus.');
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{status: int, amount: int, raw: array<string, mixed>}
     */
    private function requireSaleStatus(int $referenceId, string $exception): array
    {
        $raw = $this->oas('GetSaleStatus', StatusRequest::payload($referenceId, $this->merchantNo, $this->terminalNo), $exception);
        if (!TokenFlexJson::oasSucceeded($raw) || TokenFlexJson::data($raw) === []) {
            throw new $exception(
                TokenFlexJson::message($raw) ?: 'TokenFlex sale status could not be read.',
                TokenFlexJson::sanitize($raw),
            );
        }

        $data = TokenFlexJson::data($raw);

        return [
            'status' => (int) ($data['Status'] ?? -1),
            'amount' => (int) round((float) ($data['TransactionAmount'] ?? 0)),
            'raw' => TokenFlexJson::sanitize($raw),
        ];
    }

    private function saleStatusOrNull(int $referenceId): ?int
    {
        $raw = $this->oasOrNull('GetSaleStatus', StatusRequest::payload($referenceId, $this->merchantNo, $this->terminalNo));
        if ($raw === null) {
            return null;
        }

        if (!TokenFlexJson::oasSucceeded($raw) || TokenFlexJson::data($raw) === []) {
            return TokenFlexJson::code($raw) === '191' ? null : -1;
        }

        return (int) (TokenFlexJson::data($raw)['Status'] ?? -1);
    }

    private function oisRefund(int $referenceId, int $amount, bool $partial): RefundResponse
    {
        $decoded = $this->oisPost(
            '/PaymentCorrectionIntegrations/CreatePaymentCorrectionIntegration',
            CorrectionRequest::payload($this->terminalNo, $referenceId, $amount),
            true,
        );

        if ($this->oisDuplicateCorrection($decoded)) {
            return $this->refundSuccess(
                $referenceId,
                '200',
                'TokenFlex payment correction already exists.',
                TokenFlexJson::sanitize($decoded),
            );
        }

        if ($this->oisTransactionMissing($decoded)) {
            throw new RefundException(
                'TokenFlex payment correction cannot find the transaction yet. Wait at least 5 minutes after end of day and retry.',
                TokenFlexJson::sanitize($decoded),
            );
        }

        if (!$this->oisCorrectionSucceeded($decoded)) {
            throw new RefundException(
                TokenFlexJson::stringOrNull($decoded['detail'] ?? $decoded['message'] ?? $decoded['title'] ?? $decoded['Details'] ?? null)
                    ?: 'TokenFlex payment correction failed.',
                TokenFlexJson::sanitize($decoded),
            );
        }

        return $this->refundSuccess(
            $referenceId,
            TokenFlexJson::stringOrNull($decoded['statusCode'] ?? $decoded['status'] ?? '200'),
            TokenFlexJson::stringOrNull($decoded['message'] ?? $decoded['detail'] ?? null)
                ?? ($partial ? 'TokenFlex partial payment correction submitted.' : 'TokenFlex payment correction submitted.'),
            TokenFlexJson::sanitize($decoded),
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function oisPost(string $path, array $payload, bool $authorize, bool $retried = false): array
    {
        $url = rtrim($this->endpoints['ois'], '/') . $path;
        $this->assertHttps($url);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if ($authorize) {
            $headers['Authorization'] = 'Bearer ' . $this->oisAccessToken();
        }

        try {
            $rawBody = $this->oisHttp->post($url, json_encode($payload, JSON_THROW_ON_ERROR), $headers);
        } catch (GatewayException $e) {
            $status = (int) ($e->context()['status'] ?? 0);
            $body = (string) ($e->context()['body'] ?? '');
            $decoded = json_decode($body, true);
            if ($authorize && $status === 401 && !$retried) {
                $this->oisToken = null;
                $this->oisTokenExpiresAt = 0;

                return $this->oisPost($path, $payload, true, true);
            }
            if (is_array($decoded)) {
                return $decoded + ['status' => $decoded['status'] ?? $status];
            }

            throw new RefundException('TokenFlex OIS request failed: ' . $e->getMessage(), $e->context());
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            throw new RefundException('TokenFlex OIS returned invalid JSON.');
        }

        return $decoded;
    }

    private function oisAccessToken(): string
    {
        if ($this->oisToken !== null && time() < $this->oisTokenExpiresAt - 30) {
            return $this->oisToken;
        }

        $decoded = $this->oisPost('/Auth/Login', [
            'userName' => $this->oisUsername,
            'password' => $this->oisPassword,
        ], false);

        if (array_key_exists('isSuccess', $decoded) && !TokenFlexJson::flag($decoded['isSuccess'])) {
            throw new RefundException(
                TokenFlexJson::stringOrNull($decoded['message'] ?? null) ?: 'TokenFlex OIS login failed.',
                TokenFlexJson::sanitize($decoded),
            );
        }

        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $token = TokenFlexJson::stringOrNull($data['token'] ?? $decoded['token'] ?? null);
        if ($token === null) {
            throw new RefundException('TokenFlex OIS login did not return a token.', TokenFlexJson::sanitize($decoded));
        }

        $expiresIn = (int) ($data['expiresIn'] ?? $decoded['expiresIn'] ?? 3600);
        $this->oisToken = $token;
        $this->oisTokenExpiresAt = time() + max(60, $expiresIn);

        return $token;
    }

    /**
     * @return list<mixed>
     */
    private function transactionsForRange(string $startDate, string $endDate): array
    {
        $this->assertDateRange($startDate, $endDate, 30);
        if ($startDate === $endDate) {
            return TokenFlexJson::dataList($this->transactionsByDate($startDate));
        }

        return TokenFlexJson::dataList($this->allTransactionsByDateRange($startDate, $endDate));
    }

    /**
     * @return array<string, mixed>
     */
    private function batchQuery(string $method, int $batchNo): array
    {
        if ($batchNo < 1) {
            throw new SettlementException('TokenFlex BatchNo must be a positive integer.');
        }

        return $this->report($method, BatchRequest::withBatch($this->merchantNo, $this->terminalNo, $batchNo), SettlementException::class);
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function report(string $method, array $payload, string $exception = QueryException::class): array
    {
        $raw = $this->oas($method, $payload, $exception);
        if (!TokenFlexJson::oasSucceeded($raw)) {
            throw new $exception(
                TokenFlexJson::message($raw) ?: 'TokenFlex report query failed.',
                TokenFlexJson::sanitize($raw),
            );
        }

        return TokenFlexJson::sanitize($raw);
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function captureSuccess(int $referenceId, int $amount, array $raw): CaptureResponse
    {
        return new CaptureResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: (string) $referenceId,
            orderId: (string) $referenceId,
            authCode: null,
            rrn: null,
            resultCode: TokenFlexJson::code($raw) ?? '1',
            resultDetail: TokenFlexJson::message($raw) ?: 'TokenFlex payment confirmed.',
            raw: $raw + ['amount' => $amount],
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function cancelSuccess(int $referenceId, ?string $code, ?string $detail, array $raw): CancelResponse
    {
        return new CancelResponse(
            success: true,
            status: TransactionStatus::Cancelled,
            transactionId: (string) $referenceId,
            orderId: (string) $referenceId,
            authCode: null,
            rrn: null,
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function refundSuccess(int $referenceId, ?string $code, ?string $detail, array $raw): RefundResponse
    {
        return new RefundResponse(
            success: true,
            status: TransactionStatus::Refunded,
            transactionId: (string) $referenceId,
            orderId: (string) $referenceId,
            authCode: null,
            rrn: null,
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function referenceId(?string $orderId, ?string $transactionId, string $exception): int
    {
        $value = trim((string) ($orderId ?: $transactionId ?: ''));
        if (
            $value === ''
            || preg_match('/^[1-9]\d{0,18}$/', $value) !== 1
            || (strlen($value) === 19 && strcmp($value, '9223372036854775807') > 0)
        ) {
            throw new $exception('TokenFlex ReferenceId must be a positive Int64 in order.id or transactionId.');
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function oisCorrectionSucceeded(array $decoded): bool
    {
        if (array_key_exists('isSuccess', $decoded) && !TokenFlexJson::flag($decoded['isSuccess'])) {
            return false;
        }
        if (array_key_exists('IsSuccess', $decoded) && !TokenFlexJson::flag($decoded['IsSuccess'])) {
            return false;
        }

        $status = $decoded['status'] ?? $decoded['statusCode'] ?? $decoded['StatusCode'] ?? 200;

        return (int) $status === 200;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function oisDuplicateCorrection(array $decoded): bool
    {
        $detail = (string) ($decoded['detail'] ?? $decoded['Details'] ?? $decoded['message'] ?? '');

        return str_contains($detail, 'kayıtlı harcama itirazı bulunmaktadır');
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function oisTransactionMissing(array $decoded): bool
    {
        $detail = (string) ($decoded['detail'] ?? $decoded['Details'] ?? $decoded['message'] ?? '');

        return str_contains($detail, 'transaction kaydı bulunamadı');
    }

    private function mapSaleStatus(int $status): TransactionStatus
    {
        return match ($status) {
            self::STATUS_SUCCEEDED => TransactionStatus::Paid,
            self::STATUS_WAITING_CONFIRMATION => TransactionStatus::Authorized,
            self::STATUS_ROLLBACKED, self::STATUS_VOIDED => TransactionStatus::Cancelled,
            self::STATUS_REJECTED => TransactionStatus::Failed,
            default => TransactionStatus::Pending,
        };
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $oas = trim((string) ($this->config['oas_base_url'] ?? ''));
        $ois = trim((string) ($this->config['ois_base_url'] ?? ''));
        if ($oas !== '') {
            $endpoints['oas'] = rtrim($oas, '/');
        }
        if ($ois !== '') {
            $endpoints['ois'] = rtrim($ois, '/');
        }

        $this->assertHttps((string) ($endpoints['oas'] ?? ''));
        $this->assertHttps((string) ($endpoints['ois'] ?? ''));

        return $endpoints;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('TokenFlex endpoints must use HTTPS. Live OAS/OIS roots must be set in config.');
        }
    }

    private function assertDate(string $date, string $field): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new QueryException("TokenFlex {$field} must be YYYY-MM-DD.");
        }
    }

    private function assertDateRange(string $startDate, string $endDate, int $maxDays): void
    {
        $this->assertDate($startDate, 'startDate');
        $this->assertDate($endDate, 'endDate');
        $start = new \DateTimeImmutable($startDate);
        $end = new \DateTimeImmutable($endDate);
        if ($start > $end) {
            throw new QueryException('TokenFlex startDate cannot be after endDate.');
        }
        if ($start->diff($end)->days > $maxDays) {
            throw new QueryException("TokenFlex date range cannot exceed {$maxDays} days.");
        }
    }

    private function pollDelay(): void
    {
        $delay = (int) ($this->config['status_poll_delay_ms'] ?? 250);
        if ($delay > 0) {
            usleep($delay * 1000);
        }
    }

    /**
     * @return array<string, mixed>|string
     */
    private function decodeHealth(string $raw): array|string
    {
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $raw;
    }
}
