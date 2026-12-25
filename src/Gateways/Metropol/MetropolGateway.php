<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Metropol;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsMetropolServices;
use OmniPayment\Contracts\SupportsOtp;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Gateways\Metropol\Support\MetropolCrypto;
use OmniPayment\Gateways\Metropol\Support\MetropolJson;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
use OmniPayment\Models\Request\VerifyOtpRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\OtpResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Http\HttpClient;

final class MetropolGateway implements PaymentGatewayInterface, SupportsOtp, SupportsQuery, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsMetropolServices
{
    private const USER_REF_TYPE_CARD = '1';
    private const RETURN_TYPE_CANCEL = 1;
    private const RETURN_TYPE_REFUND = 2;
    private const TOKEN_RETRY_CODES = [90001, 90003, 7001];

    private HttpClient $http;

    private string $baseUrl;

    private string $consumerId;

    private string $consumerName;

    private string $refNo;

    private string $accessKey;

    private string $saltKey;

    private string $merchantCode;

    private string $terminalCode;

    private ?string $token = null;

    private int $tokenExpiresAt = 0;

    /** @var array<string, mixed>|null */
    private ?array $otpContext = null;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        foreach (['consumer_id', 'consumer_name', 'ref_no', 'access_key', 'salt_key', 'merchant_code', 'terminal_code'] as $required) {
            if (!isset($this->config[$required]) || trim((string) $this->config[$required]) === '') {
                throw new GatewayException("Metropol config [{$required}] is required.");
            }
        }

        $this->consumerId = trim((string) $this->config['consumer_id']);
        $this->consumerName = trim((string) $this->config['consumer_name']);
        $this->refNo = trim((string) $this->config['ref_no']);
        $this->accessKey = trim((string) $this->config['access_key']);
        $this->saltKey = (string) $this->config['salt_key'];
        $saltLength = strlen($this->saltKey);
        if (!in_array($saltLength, [16, 24, 32], true)) {
            throw new GatewayException('Metropol salt_key must be 16, 24, or 32 bytes.');
        }
        $this->merchantCode = trim((string) $this->config['merchant_code']);
        $this->terminalCode = trim((string) $this->config['terminal_code']);

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $override = trim((string) ($this->config['api_base_url'] ?? ''));
        $this->baseUrl = rtrim($override !== '' ? $override : (string) ($endpoints[$mode]['api'] ?? ''), '/');
        $this->assertHttps($this->baseUrl);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
    }

    public function name(): string
    {
        return 'metropol';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Metropol payments support TRY only.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Metropol amount must be greater than 0.');
        }

        $saleRef = $this->saleRef($request->order?->id, $request->transactionId, PaymentException::class);
        $cardNo = $this->cardNo($request->paymentCode, $request->card?->number, PaymentException::class);
        $wallets = MetropolJson::wallets($this->usableWallets($cardNo));
        $wallet = $this->resolveWallet($wallets, $request->walletId, $request->productId);

        $raw = $this->sendOtp($cardNo, $request->amount);
        $otpRef = MetropolJson::stringOrNull(MetropolJson::get($raw, 'OtpRefCode'));
        if (!MetropolJson::succeeded($raw) || $otpRef === null) {
            throw new PaymentException(
                MetropolJson::message($raw) ?: 'Metropol OTP could not be sent.',
                MetropolJson::sanitize($raw),
            );
        }

        $this->otpContext = [
            'saleRef' => $saleRef,
            'cardNo' => $cardNo,
            'amount' => $request->amount,
            'otpRef' => $otpRef,
            'productId' => (int) ($wallet['ProductId'] ?? 0),
            'walletId' => (int) ($wallet['WalletId'] ?? 0),
            'wallets' => $wallets,
        ];

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Pending,
            transactionId: $otpRef,
            orderId: $saleRef,
            authCode: null,
            rrn: null,
            resultCode: (string) MetropolJson::code($raw),
            resultDetail: MetropolJson::message($raw) ?: 'OTP required.',
            raw: MetropolJson::sanitize($raw) + [
                'otpRequired' => true,
                'otpRefCode' => $otpRef,
                'saleRefCode' => $saleRef,
                'amount' => $request->amount,
                'productId' => $this->otpContext['productId'],
                'walletId' => $this->otpContext['walletId'],
                'wallets' => $wallets,
                'cardMasked' => MetropolJson::maskCard($cardNo),
            ],
        );
    }

    public function verifyOtp(VerifyOtpRequest $request): OtpResponse
    {
        $otp = trim($request->otpCode);
        if ($otp === '') {
            throw new PaymentException('Metropol otpCode is required.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Metropol VerifyOtp amount must be greater than 0.');
        }

        $saleRef = $this->saleRef($request->referenceTransactionId, $this->contextString('saleRef'), PaymentException::class);
        $cardNo = $this->cardNo($request->paymentCode, $this->contextString('cardNo'), PaymentException::class);
        $otpRef = trim((string) ($request->otpRefCode ?: $this->contextString('otpRef') ?: ''));
        if ($otpRef === '') {
            throw new PaymentException('Metropol otpRefCode is required.');
        }

        $contextAmount = $this->otpContext['amount'] ?? null;
        if (is_int($contextAmount) && $contextAmount !== $request->amount) {
            throw new PaymentException('Metropol OTP amount must match the SendOtp amount.');
        }

        $productId = $request->productId ?? $this->contextInt('productId') ?? (int) ($this->config['product_id'] ?? 0);
        $walletId = $request->walletId ?? $this->contextInt('walletId') ?? (int) ($this->config['wallet_id'] ?? 0);
        if ($productId < 1) {
            throw new PaymentException('Metropol productId is required.');
        }
        if ($walletId < 1) {
            throw new PaymentException('Metropol walletId is required.');
        }

        $payload = [
            'MerchantCode' => $this->merchantCode,
            'TerminalCode' => $this->terminalCode,
            'UserRefNo' => $cardNo,
            'UserRefType' => self::USER_REF_TYPE_CARD,
            'ProductId' => $productId,
            'WalletId' => $walletId,
            'TransactionAmount' => MetropolJson::toMajor($request->amount),
            'SaleRefCode' => $saleRef,
            'OtpRefCode' => $otpRef,
            'Otp' => $otp,
            'BranchName' => trim((string) ($this->config['branch_name'] ?? '')),
        ];

        $raw = $this->authedPost('/vpos/v3/sale/salewithotp', $payload, PaymentException::class);
        if (!MetropolJson::succeeded($raw)) {
            throw new PaymentException(
                MetropolJson::message($raw) ?: 'Metropol sale failed.',
                MetropolJson::sanitize($raw),
            );
        }

        $this->otpContext = null;
        $transactionId = MetropolJson::stringOrNull(MetropolJson::get($raw, 'TransactionId'));

        return new OtpResponse(
            true,
            (string) MetropolJson::code($raw),
            MetropolJson::message($raw) ?: 'Metropol sale completed.',
            MetropolJson::sanitize($raw) + [
                'saleRefCode' => MetropolJson::stringOrNull(MetropolJson::get($raw, 'SaleRefCode')) ?? $saleRef,
                'transactionId' => $transactionId,
                'amount' => $request->amount,
                'status' => TransactionStatus::Paid->value,
            ],
        );
    }

    public function resendOtp(ResendOtpRequest $request): OtpResponse
    {
        $saleRef = $this->saleRef($request->referenceTransactionId, $this->contextString('saleRef'), PaymentException::class);
        $cardNo = $this->cardNo($request->paymentCode, $this->contextString('cardNo'), PaymentException::class);
        $amount = $request->amount ?? $this->contextInt('amount');
        if ($amount === null || $amount <= 0) {
            throw new PaymentException('Metropol resendOtp amount is required.');
        }

        $raw = $this->sendOtp($cardNo, $amount);
        $otpRef = MetropolJson::stringOrNull(MetropolJson::get($raw, 'OtpRefCode'));
        if (!MetropolJson::succeeded($raw) || $otpRef === null) {
            throw new PaymentException(
                MetropolJson::message($raw) ?: 'Metropol OTP could not be resent.',
                MetropolJson::sanitize($raw),
            );
        }

        if ($this->otpContext !== null) {
            $this->otpContext['otpRef'] = $otpRef;
            $this->otpContext['amount'] = $amount;
            $this->otpContext['saleRef'] = $saleRef;
            $this->otpContext['cardNo'] = $cardNo;
        }

        return new OtpResponse(
            true,
            (string) MetropolJson::code($raw),
            MetropolJson::message($raw) ?: 'OTP resent.',
            MetropolJson::sanitize($raw) + [
                'otpRefCode' => $otpRef,
                'saleRefCode' => $saleRef,
            ],
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $transactionId = $this->transactionId($request->transactionId, null, QueryException::class);
        $raw = $this->authedPost('/vpos/v2/sale/querysaleinfo', [
            'MerchantCode' => $this->merchantCode,
            'TerminalCode' => $this->terminalCode,
            'TransactionId' => $transactionId,
        ], QueryException::class);

        if (!MetropolJson::succeeded($raw)) {
            throw new QueryException(
                MetropolJson::message($raw) ?: 'Metropol sale could not be queried.',
                MetropolJson::sanitize($raw),
            );
        }

        $amount = MetropolJson::toMinor(MetropolJson::get($raw, 'TransactionAmount'));

        return new QueryResponse(
            success: true,
            resultCode: (string) MetropolJson::code($raw),
            resultDetail: MetropolJson::message($raw),
            transactions: [[
                'transactionId' => MetropolJson::stringOrNull(MetropolJson::get($raw, 'TransactionId')) ?? (string) $transactionId,
                'amount' => $amount,
            ]],
            raw: MetropolJson::sanitize($raw),
            pending: false,
            status: TransactionStatus::Paid->value,
        );
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        return $this->returnSale(
            $request->referenceTransactionId,
            $request->transactionId,
            $request->orderId,
            $request->amount,
            false,
            RefundException::class,
        );
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $refund = $this->returnSale(
            $request->referenceTransactionId,
            $request->transactionId,
            $request->orderId,
            $request->amount,
            true,
            RefundException::class,
        );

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

    public function cancel(CancelRequest $request): CancelResponse
    {
        $refund = $this->returnSale(
            $request->referenceTransactionId,
            $request->transactionId,
            null,
            null,
            false,
            CancelException::class,
            self::RETURN_TYPE_CANCEL,
        );

        return new CancelResponse(
            success: $refund->success,
            status: TransactionStatus::Cancelled,
            transactionId: $refund->transactionId,
            orderId: $refund->orderId,
            authCode: $refund->authCode,
            rrn: $refund->rrn,
            resultCode: $refund->resultCode,
            resultDetail: $refund->resultDetail,
            raw: $refund->raw,
        );
    }

    public function usableWallets(string $cardNo): array
    {
        $cardNo = $this->cardNo($cardNo, null, PaymentException::class);
        $raw = $this->authedPost('/vpos/v2/account/usablewalletlist', [
            'MerchantCode' => $this->merchantCode,
            'CardNo' => $cardNo,
        ], PaymentException::class);

        if (!MetropolJson::succeeded($raw)) {
            throw new PaymentException(
                MetropolJson::message($raw) ?: 'Metropol wallets could not be read.',
                MetropolJson::sanitize($raw),
            );
        }

        return MetropolJson::sanitize($raw) + [
            'Wallets' => MetropolJson::wallets($raw),
        ];
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function returnSale(
        string $saleRef,
        ?string $transactionId,
        ?string $orderId,
        ?int $returnAmount,
        bool $partial,
        string $exception,
        ?int $forcedType = null,
    ): RefundResponse {
        $saleRef = $this->saleRef($orderId, $saleRef, $exception);
        $id = $this->transactionId($transactionId, null, $exception);
        $sale = $this->saleInfo($id, $exception);
        $original = MetropolJson::toMinor(MetropolJson::get($sale, 'TransactionAmount'));
        if ($original === null || $original <= 0) {
            throw new $exception('Metropol original sale amount could not be read.', MetropolJson::sanitize($sale));
        }

        $amount = $returnAmount ?? $original;
        if ($amount <= 0) {
            throw new $exception('Metropol return amount must be greater than 0.');
        }
        if ($amount > $original) {
            throw new $exception('Metropol return amount cannot exceed the sale amount.');
        }
        if ($partial && $amount >= $original) {
            throw new $exception('Metropol partial refund amount must be less than the sale amount.');
        }

        $returnType = $forcedType ?? self::RETURN_TYPE_REFUND;

        $raw = $this->authedPost('/vpos/v2/sale/return', [
            'MerchantCode' => $this->merchantCode,
            'TerminalCode' => $this->terminalCode,
            'SaleRefCode' => $saleRef,
            'TransactionId' => $id,
            'TransactionAmount' => MetropolJson::toMajor($original),
            'ReturnAmount' => MetropolJson::toMajor($amount),
            'ReturnType' => $returnType,
        ], $exception);

        if (!MetropolJson::succeeded($raw)) {
            throw new $exception(
                MetropolJson::message($raw) ?: 'Metropol return failed.',
                MetropolJson::sanitize($raw),
            );
        }

        $status = $returnType === self::RETURN_TYPE_CANCEL ? TransactionStatus::Cancelled : TransactionStatus::Refunded;

        return new RefundResponse(
            success: true,
            status: $status,
            transactionId: MetropolJson::stringOrNull(MetropolJson::get($raw, 'TransactionId')) ?? (string) $id,
            orderId: MetropolJson::stringOrNull(MetropolJson::get($raw, 'SaleRefCode')) ?? $saleRef,
            authCode: null,
            rrn: null,
            resultCode: (string) MetropolJson::code($raw),
            resultDetail: MetropolJson::message($raw),
            raw: MetropolJson::sanitize($raw) + [
                'returnType' => $returnType,
                'amount' => $amount,
            ],
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function saleInfo(int $transactionId, string $exception): array
    {
        $raw = $this->authedPost('/vpos/v2/sale/querysaleinfo', [
            'MerchantCode' => $this->merchantCode,
            'TerminalCode' => $this->terminalCode,
            'TransactionId' => $transactionId,
        ], $exception);

        if (!MetropolJson::succeeded($raw)) {
            throw new $exception(
                MetropolJson::message($raw) ?: 'Metropol sale could not be queried.',
                MetropolJson::sanitize($raw),
            );
        }

        return $raw;
    }

    /**
     * @return array<string, mixed>
     */
    private function sendOtp(string $cardNo, int $amount): array
    {
        return $this->authedPost('/vpos/v3/sale/sendotp', [
            'MerchantCode' => $this->merchantCode,
            'TerminalCode' => $this->terminalCode,
            'UserRefNo' => $cardNo,
            'UserRefType' => self::USER_REF_TYPE_CARD,
            'TransactionAmount' => MetropolJson::toMajor($amount),
        ], PaymentException::class);
    }

    /**
     * @param list<array<string, mixed>> $wallets
     * @return array<string, mixed>
     */
    private function resolveWallet(array $wallets, ?int $walletId, ?int $productId): array
    {
        $walletId ??= isset($this->config['wallet_id']) ? (int) $this->config['wallet_id'] : null;
        $productId ??= isset($this->config['product_id']) ? (int) $this->config['product_id'] : null;

        if ($walletId !== null || $productId !== null) {
            $matches = [];
            foreach ($wallets as $wallet) {
                $matchesWallet = $walletId === null || (int) ($wallet['WalletId'] ?? 0) === $walletId;
                $matchesProduct = $productId === null || (int) ($wallet['ProductId'] ?? 0) === $productId;
                if ($matchesWallet && $matchesProduct) {
                    $matches[] = $wallet;
                }
            }

            if (count($matches) === 1) {
                return $matches[0];
            }

            if ($matches === []) {
                throw new PaymentException('Metropol wallet/product selection is not available for this card.', [
                    'wallets' => $wallets,
                ]);
            }

            throw new PaymentException('Metropol wallet/product selection matches multiple wallets; productId and walletId are required.', [
                'wallets' => $wallets,
            ]);
        }

        if (count($wallets) === 1) {
            return $wallets[0];
        }

        if ($wallets === []) {
            throw new PaymentException('Metropol card has no usable wallet.');
        }

        throw new PaymentException('Metropol card has multiple wallets; productId and walletId are required.', [
            'wallets' => $wallets,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function authedPost(string $path, array $payload, string $exception, bool $retried = false): array
    {
        $decoded = $this->post($path, $payload, $this->accessToken(), $exception);
        if (!$retried && in_array(MetropolJson::code($decoded), self::TOKEN_RETRY_CODES, true)) {
            $this->token = null;
            $this->tokenExpiresAt = 0;

            return $this->authedPost($path, $payload, $exception, true);
        }

        return $decoded;
    }

    private function accessToken(): string
    {
        if ($this->token !== null && time() < $this->tokenExpiresAt - 30) {
            return $this->token;
        }

        $createDate = $this->serverDate();
        $secure = MetropolCrypto::encryptAccessData(json_encode([
            'AccessKey' => $this->accessKey,
            'CreateDate' => $createDate,
        ], JSON_THROW_ON_ERROR), $this->saltKey);

        $decoded = $this->post('/auth/v1/generatetoken', [
            'ConsumerId' => $this->consumerId,
            'ConsumerName' => $this->consumerName,
            'SecureAccessData' => $secure,
            'RefNo' => $this->refNo,
        ], null, GatewayException::class);

        $token = MetropolJson::token($decoded);
        if ($token === null || !MetropolJson::tokenSucceeded($decoded)) {
            throw new GatewayException(
                MetropolJson::message($decoded) ?: 'Metropol token could not be generated.',
                MetropolJson::sanitize($decoded),
            );
        }

        $this->token = $token;
        $this->tokenExpiresAt = $this->tokenExpiry(MetropolJson::expiration($decoded));

        return $token;
    }

    private function serverDate(): string
    {
        $url = $this->baseUrl . '/auth/v1/GenerateToken/getdate';
        $this->assertHttps($url);

        try {
            $raw = trim($this->http->request('GET', $url, '', ['Accept' => 'text/plain, application/json']), " \t\n\r\"");
            if ($raw !== '') {
                return $raw;
            }
        } catch (GatewayException) {
        }

        return gmdate('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, ?string $token, string $exception): array
    {
        $url = $this->baseUrl . $path;
        $this->assertHttps($url);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        try {
            $raw = $this->http->post($url, json_encode($payload, JSON_THROW_ON_ERROR), $headers);
        } catch (GatewayException $e) {
            throw new $exception('Metropol request failed: ' . $e->getMessage(), $e->context());
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new $exception('Metropol returned invalid JSON.');
        }

        return $decoded;
    }

    private function tokenExpiry(?string $expiration): int
    {
        if ($expiration !== null) {
            $timestamp = strtotime($expiration);
            if ($timestamp !== false) {
                return $timestamp;
            }
        }

        return time() + 3000;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function saleRef(?string $orderId, ?string $fallback, string $exception): string
    {
        $value = trim((string) ($orderId ?: $fallback ?: ''));
        if ($value === '') {
            throw new $exception('Metropol SaleRefCode is required in order.id or referenceTransactionId.');
        }

        return $value;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function cardNo(?string $primary, ?string $fallback, string $exception): string
    {
        $card = MetropolJson::digits((string) ($primary ?: $fallback ?: ''));
        if (strlen($card) !== 16) {
            throw new $exception('Metropol card number must be 16 digits.');
        }

        return $card;
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function transactionId(?string $primary, ?string $fallback, string $exception): int
    {
        $value = trim((string) ($primary ?: $fallback ?: ''));
        if ($value === '' || preg_match('/^[1-9]\d*$/', $value) !== 1) {
            throw new $exception('Metropol TransactionId must be a positive integer.');
        }

        return (int) $value;
    }

    private function contextString(string $key): ?string
    {
        $value = $this->otpContext[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function contextInt(string $key): ?int
    {
        $value = $this->otpContext[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Metropol endpoints must use HTTPS.');
        }
    }
}
