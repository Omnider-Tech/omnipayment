<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Pluxee;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Gateways\Pluxee\Support\PluxeeCrypto;
use OmniPayment\Gateways\Pluxee\Support\PluxeeXml;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Http\HttpClient;

final class PluxeeGateway implements PaymentGatewayInterface, SupportsRefund, SupportsPartialRefund, SupportsReversal
{
    private const LOGIN_RETRY_CODES = [5, 6];

    private const PAYMENT_RETRY_CODES = [33, 34];

    private const LOGIN_CONTRACT = 'ILoginWS';

    private const PAYMENT_CONTRACT = 'IPaymentWS';

    private HttpClient $http;

    private string $loginUrl;

    private string $paymentUrl;

    private string $username;

    private string $password;

    private string $merchantNo;

    private string $terminalNo;

    private string $paymentKey;

    private string $paymentExponent;

    private string $hmacKey;

    private ?string $wsToken = null;

    /** @var array{externalRrn: string, amount: string, gsm: string, txnCode: string}|null */
    private ?array $lastSale = null;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->username = $this->required(['username', 'user_name']);
        $this->password = $this->required(['password']);
        $this->merchantNo = $this->required(['merchant_no', 'merchant_code', 'merchantNo']);
        $this->terminalNo = $this->required(['terminal_no', 'terminal_code', 'terminalNo']);
        $this->paymentKey = $this->required(['payment_key', 'public_key']);
        $this->paymentExponent = trim((string) ($this->config['payment_exponent'] ?? 'AQAB')) ?: 'AQAB';
        $this->hmacKey = trim((string) ($this->config['hmac_key'] ?? ''));

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->loginUrl = $this->resolveUrl(
            (string) ($this->config['login_url'] ?? $this->config['base_url'] ?? ''),
            (string) ($endpoints[$mode]['login'] ?? ''),
        );
        $this->paymentUrl = $this->resolveUrl(
            (string) ($this->config['payment_url'] ?? $this->config['payment_base_url'] ?? ''),
            (string) ($endpoints[$mode]['payment'] ?? ''),
        );
        $this->assertHttps($this->loginUrl);
        $this->assertHttps($this->paymentUrl);

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
    }

    public function name(): string
    {
        return 'pluxee';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if (strtoupper($request->currency) !== 'TRY') {
            throw new PaymentException('Pluxee payments support TRY only.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Pluxee amount must be greater than 0.');
        }

        $gsm = $this->gsm($request->phone, $request->customerNumber, PaymentException::class);
        $otp = $this->otp($request->otpCode, $request->paymentCode);
        $externalRrn = $this->externalRrn($request->order?->id, $request->transactionId);
        $amount = Currency::toDecimal($request->amount);
        $txnCode = PluxeeCrypto::encryptOtp($otp, $this->paymentKey, $this->paymentExponent);
        $fields = $this->paymentFields($this->actionToken(), 'N', $externalRrn, $txnCode, $amount, $gsm, $request->order?->description);
        $this->lastSale = [
            'externalRrn' => $externalRrn,
            'amount' => $amount,
            'gsm' => $gsm,
            'txnCode' => $txnCode,
        ];

        try {
            $result = $this->makePayment($fields);
        } catch (GatewayException $e) {
            if (!empty($e->context()['noResponse'])) {
                $this->technicalReverse($fields);
                throw new PaymentException('Pluxee payment response was not received; technical reverse was attempted.', $e->context(), previous: $e);
            }
            throw new PaymentException($e->getMessage(), $e->context(), previous: $e);
        }

        $code = PluxeeXml::code($result);
        if (in_array($code, self::PAYMENT_RETRY_CODES, true)) {
            $fields['WsToken'] = $this->actionToken();
            $fields['TxnStatus'] = 'N';
            try {
                $result = $this->makePayment($fields);
            } catch (GatewayException $e) {
                if (!empty($e->context()['noResponse'])) {
                    $this->technicalReverse($fields);
                    throw new PaymentException('Pluxee payment response was not received; technical reverse was attempted.', $e->context(), previous: $e);
                }
                throw new PaymentException($e->getMessage(), $e->context(), previous: $e);
            }
            $code = PluxeeXml::code($result);
        }

        $this->assertSignature($result, $externalRrn, PaymentException::class);
        $success = $code === 0;
        $rrn = PluxeeXml::stringOrNull($result['Rrn'] ?? null);
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: $rrn,
            orderId: $request->order?->id ?? $externalRrn,
            authCode: null,
            rrn: $rrn,
            resultCode: (string) $code,
            resultDetail: PluxeeXml::message($result),
            raw: PluxeeXml::sanitize($result) + ['externalRrn' => $externalRrn],
        );
        if (!$success) {
            throw new PaymentException($response->resultDetail ?: 'Pluxee payment failed.', $response->raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        if ($request->amount === null) {
            throw new RefundException('Pluxee refund amount is required.');
        }

        return $this->makeRefund(
            $request->referenceTransactionId,
            $request->amount,
            $request->currency,
            $request->transactionId ?? $request->orderId,
            $request->orderId,
            RefundResponse::class,
        );
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        return $this->makeRefund(
            $request->referenceTransactionId,
            $request->amount,
            $request->currency,
            $request->transactionId ?? $request->orderId,
            $request->orderId,
            PartialRefundResponse::class,
        );
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $externalRrn = trim($request->referenceTransactionId);
        if ($externalRrn === '') {
            throw new ReversalException('Pluxee ExternalRrn is required for reversal.');
        }
        if ($this->lastSale === null || $this->lastSale['externalRrn'] !== $externalRrn) {
            throw new ReversalException('Pluxee reversal requires the original sale context from the same process.');
        }

        $fields = $this->paymentFields(
            $this->actionToken(),
            'R',
            $externalRrn,
            $this->lastSale['txnCode'],
            $this->lastSale['amount'],
            $this->lastSale['gsm'],
            null,
        );

        try {
            $result = $this->makePayment($fields);
        } catch (GatewayException $e) {
            throw new ReversalException($e->getMessage(), $e->context(), previous: $e);
        }

        $code = PluxeeXml::code($result);
        if (in_array($code, self::PAYMENT_RETRY_CODES, true)) {
            $fields['WsToken'] = $this->actionToken();
            try {
                $result = $this->makePayment($fields);
            } catch (GatewayException $e) {
                throw new ReversalException($e->getMessage(), $e->context(), previous: $e);
            }
            $code = PluxeeXml::code($result);
        }

        $success = $code === 0;
        $rrn = PluxeeXml::stringOrNull($result['Rrn'] ?? null);
        $response = new ReversalResponse(
            success: $success,
            status: $success ? TransactionStatus::Reversed : TransactionStatus::Failed,
            transactionId: $rrn,
            orderId: $request->orderId ?? $externalRrn,
            authCode: null,
            rrn: $rrn,
            resultCode: (string) $code,
            resultDetail: PluxeeXml::message($result),
            raw: PluxeeXml::sanitize($result) + ['externalRrn' => $externalRrn],
        );
        if (!$success) {
            throw new ReversalException($response->resultDetail ?: 'Pluxee reversal failed.', $response->raw);
        }

        return $response;
    }

    /**
     * @template T of RefundResponse
     * @param class-string<T> $responseClass
     * @return T
     */
    private function makeRefund(
        string $originalRrn,
        int $amount,
        string $currency,
        ?string $externalRrn,
        ?string $orderId,
        string $responseClass,
    ): RefundResponse {
        if (strtoupper($currency) !== 'TRY') {
            throw new RefundException('Pluxee refunds support TRY only.');
        }
        if ($amount <= 0) {
            throw new RefundException('Pluxee refund amount must be greater than 0.');
        }
        $originalRrn = trim($originalRrn);
        if ($originalRrn === '') {
            throw new RefundException('Pluxee OriginalRrn is required.');
        }

        $fields = [
            'WsToken' => $this->actionToken(),
            'TxnStatus' => 'N',
            'MerchantNo' => $this->merchantNo,
            'TerminalNo' => $this->terminalNo,
            'TxnCode' => '',
            'Amount' => Currency::toDecimal($amount),
            'OriginalRrn' => $originalRrn,
        ];
        $refundRrn = trim((string) ($externalRrn ?? ''));
        if ($refundRrn !== '') {
            $fields['ExternalRrn'] = $refundRrn;
        }

        try {
            $result = $this->soapRefund($fields);
        } catch (GatewayException $e) {
            throw new RefundException($e->getMessage(), $e->context(), previous: $e);
        }

        $code = PluxeeXml::code($result);
        if (in_array($code, self::PAYMENT_RETRY_CODES, true)) {
            $fields['WsToken'] = $this->actionToken();
            try {
                $result = $this->soapRefund($fields);
            } catch (GatewayException $e) {
                throw new RefundException($e->getMessage(), $e->context(), previous: $e);
            }
            $code = PluxeeXml::code($result);
        }

        $success = $code === 0;
        $rrn = PluxeeXml::stringOrNull($result['Rrn'] ?? null);
        $response = new $responseClass(
            success: $success,
            status: $success ? TransactionStatus::Refunded : TransactionStatus::Failed,
            transactionId: $rrn,
            orderId: $orderId,
            authCode: null,
            rrn: $rrn,
            resultCode: (string) $code,
            resultDetail: PluxeeXml::message($result),
            raw: PluxeeXml::sanitize($result) + ['originalRrn' => $originalRrn],
        );
        if (!$success) {
            throw new RefundException($response->resultDetail ?: 'Pluxee refund failed.', $response->raw);
        }

        return $response;
    }

    /**
     * @return array<string, scalar|null>
     */
    private function paymentFields(
        string $wsToken,
        string $txnStatus,
        string $externalRrn,
        string $txnCode,
        string $amount,
        string $gsm,
        ?string $externalInfo,
    ): array {
        $fields = [
            'WsToken' => $wsToken,
            'TxnType' => 'OtpPayment',
            'TxnStatus' => $txnStatus,
            'MerchantNo' => $this->merchantNo,
            'TerminalNo' => $this->terminalNo,
            'ExternalRrn' => $externalRrn,
            'TxnCode' => $txnCode,
            'ServiceId' => '',
            'Amount' => $amount,
            'Gsm' => $gsm,
        ];
        $info = trim((string) $externalInfo);
        if ($info !== '') {
            $fields['ExternalInfo'] = $info;
        }

        return $fields;
    }

    /**
     * @param array<string, scalar|null> $fields
     * @return array<string, string|null>
     */
    private function makePayment(array $fields): array
    {
        return $this->soap(
            $this->paymentUrl,
            PluxeeXml::PAYMENT_NS,
            PluxeeXml::PAYMENT_MODEL_NS,
            self::PAYMENT_CONTRACT,
            'MakePayment',
            'paymentInfo',
            'MakePaymentResult',
            $fields,
        );
    }

    /**
     * @param array<string, scalar|null> $fields
     * @return array<string, string|null>
     */
    private function soapRefund(array $fields): array
    {
        return $this->soap(
            $this->paymentUrl,
            PluxeeXml::PAYMENT_NS,
            PluxeeXml::PAYMENT_MODEL_NS,
            self::PAYMENT_CONTRACT,
            'MakeRefund',
            'refundInfo',
            'MakeRefundResult',
            $fields,
        );
    }

    private function actionToken(): string
    {
        $login = $this->login();
        $code = PluxeeXml::code($login);
        if (in_array($code, self::LOGIN_RETRY_CODES, true)) {
            $this->wsToken = null;
            $login = $this->login();
            $code = PluxeeXml::code($login);
        }
        if ($code !== 0) {
            throw new PaymentException(PluxeeXml::message($login) ?: 'Pluxee login failed.', PluxeeXml::sanitize($login));
        }
        $wsToken = PluxeeXml::stringOrNull($login['Token'] ?? null);
        if ($wsToken === null) {
            throw new PaymentException('Pluxee login token is missing.');
        }
        $this->wsToken = $wsToken;

        $action = $this->createActionToken($wsToken);
        $code = PluxeeXml::code($action);
        if (in_array($code, self::LOGIN_RETRY_CODES, true)) {
            $this->wsToken = null;
            $login = $this->login();
            if (PluxeeXml::code($login) !== 0) {
                throw new PaymentException(PluxeeXml::message($login) ?: 'Pluxee login failed.', PluxeeXml::sanitize($login));
            }
            $wsToken = PluxeeXml::stringOrNull($login['Token'] ?? null);
            if ($wsToken === null) {
                throw new PaymentException('Pluxee login token is missing.');
            }
            $this->wsToken = $wsToken;
            $action = $this->createActionToken($wsToken);
            $code = PluxeeXml::code($action);
        }
        if ($code !== 0) {
            throw new PaymentException(PluxeeXml::message($action) ?: 'Pluxee action token failed.', PluxeeXml::sanitize($action));
        }
        $token = PluxeeXml::stringOrNull($action['Token'] ?? null);
        if ($token === null) {
            throw new PaymentException('Pluxee action token is missing.');
        }

        return $token;
    }

    /**
     * @return array<string, string|null>
     */
    private function login(): array
    {
        return $this->soap(
            $this->loginUrl,
            PluxeeXml::LOGIN_NS,
            PluxeeXml::LOGIN_MODEL_NS,
            self::LOGIN_CONTRACT,
            'LoginWsUser',
            'wsUserInfo',
            'LoginWsUserResult',
            [
                'Password' => $this->password,
                'UserName' => $this->username,
            ],
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function createActionToken(string $wsToken): array
    {
        return $this->soap(
            $this->loginUrl,
            PluxeeXml::LOGIN_NS,
            PluxeeXml::LOGIN_MODEL_NS,
            self::LOGIN_CONTRACT,
            'CreateActionToken',
            'actionTokenRequest',
            'CreateActionTokenResult',
            [
                'ActionType' => 'SodexoPayment',
                'WsToken' => $wsToken,
                'MerchantNo' => $this->merchantNo,
                'TerminalNo' => $this->terminalNo,
                'ExternalProfileId' => '',
            ],
        );
    }

    /**
     * @param array<string, scalar|null> $fields
     * @return array<string, string|null>
     */
    private function soap(
        string $url,
        string $serviceNs,
        string $modelNs,
        string $contract,
        string $operation,
        string $parameter,
        string $resultName,
        array $fields,
    ): array {
        $this->assertHttps($url);
        $body = PluxeeXml::envelope($serviceNs, $modelNs, $operation, $parameter, $fields);
        $soapAction = $serviceNs . '/' . $contract . '/' . $operation;

        try {
            $raw = $this->http->post($url, $body, [
                'Content-Type' => 'text/xml; charset=utf-8',
                'SOAPAction' => '"' . $soapAction . '"',
                'Accept' => 'text/xml',
            ]);
        } catch (GatewayException $e) {
            $status = $e->context()['status'] ?? null;
            $responseBody = (string) ($e->context()['body'] ?? '');
            if ($status === 403 || str_contains($responseBody, 'Attention Required')) {
                throw new GatewayException(
                    'Pluxee service is unreachable. The server IP must be allowlisted.',
                    $e->context() + ['noResponse' => false],
                    previous: $e,
                );
            }
            throw new GatewayException(
                'Pluxee service did not return a response.',
                $e->context() + ['noResponse' => true],
                previous: $e,
            );
        }

        if ($raw === '' || !str_contains($raw, '<')) {
            throw new GatewayException('Pluxee service did not return a response.', ['_body' => $raw, 'noResponse' => true]);
        }

        try {
            return PluxeeXml::result($raw, $resultName);
        } catch (GatewayException $e) {
            throw new GatewayException($e->getMessage(), $e->context() + ['noResponse' => !empty($e->context()['noResponse'])], previous: $e);
        }
    }

    /**
     * @param array<string, scalar|null> $fields
     */
    private function technicalReverse(array $fields): void
    {
        try {
            $fields['WsToken'] = $this->actionToken();
            $fields['TxnStatus'] = 'R';
            unset($fields['Rrn']);
            $this->makePayment($fields);
        } catch (GatewayException) {
        }
    }

    /**
     * @param array<string, mixed> $result
     * @param class-string<GatewayException> $exception
     */
    private function assertSignature(array $result, string $externalRrn, string $exception): void
    {
        if ($this->hmacKey === '') {
            return;
        }
        $signature = PluxeeXml::stringOrNull($result['RequestSignature'] ?? null);
        if ($signature === null) {
            return;
        }
        $expected = PluxeeCrypto::requestSignature($externalRrn, $this->hmacKey);
        if (!hash_equals($expected, $signature)) {
            throw new $exception('Pluxee RequestSignature is invalid.');
        }
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function gsm(?string $primary, ?string $fallback, string $exception): string
    {
        $digits = preg_replace('/\D/', '', (string) ($primary ?: $fallback ?: '')) ?? '';
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }
        if (preg_match('/^5\d{9}$/', $digits) !== 1) {
            throw new $exception('Pluxee GSM must be 10 digits starting with 5.');
        }

        return $digits;
    }

    private function otp(?string $primary, ?string $fallback): string
    {
        $otp = trim((string) ($primary ?: $fallback ?: ''));
        if ($otp === '') {
            throw new PaymentException('Pluxee OTP is required.');
        }

        return $otp;
    }

    private function externalRrn(?string $orderId, ?string $transactionId): string
    {
        $value = trim((string) ($orderId ?: $transactionId ?: ''));
        if ($value !== '') {
            return $value;
        }
        $rrn = '';
        for ($i = 0; $i < 12; $i++) {
            $rrn .= (string) random_int(0, 9);
        }

        return $rrn;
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

        throw new GatewayException('Pluxee config [' . $keys[0] . '] is required.');
    }

    private function resolveUrl(string $override, string $fallback): string
    {
        $url = trim($override);
        if ($url === '') {
            return $fallback;
        }

        return preg_replace('/\?wsdl$/i', '', $url) ?: $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Pluxee endpoints must use HTTPS.');
        }
    }
}
