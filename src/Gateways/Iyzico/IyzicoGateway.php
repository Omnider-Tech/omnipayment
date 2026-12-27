<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsIyzicoServices;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRecurring;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Contracts\SupportsSettlementQuery;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Contracts\SupportsWebhookVerification;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Exceptions\SettlementException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Iyzico\Requests\ApiRequest as IyzicoApiRequest;
use OmniPayment\Gateways\Iyzico\Requests\CallbackRequest as IyzicoCallbackRequest;
use OmniPayment\Gateways\Iyzico\Requests\PaymentFormRequest as IyzicoPaymentFormRequest;
use OmniPayment\Gateways\Iyzico\Responses\ApiResponse as IyzicoApiResponse;
use OmniPayment\Gateways\Iyzico\Responses\CallbackResponse as IyzicoCallbackResponse;
use OmniPayment\Gateways\Iyzico\Responses\PaymentFormResponse as IyzicoPaymentFormResponse;
use OmniPayment\Gateways\Iyzico\Responses\QueryResponse as IyzicoQueryResponse;
use OmniPayment\Gateways\Iyzico\Support\IyzicoClient;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\RecurringRequest;
use OmniPayment\Models\Request\RecurringUpdateRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ReversalRequest;
use OmniPayment\Models\Request\SettlementDetailRequest;
use OmniPayment\Models\Request\SettlementRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\OpenBatchResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RecurringQueryResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Models\Response\SettlementDetailResponse;
use OmniPayment\Models\Response\SettlementResponse;
use OmniPayment\Models\Response\SettlementTotal;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Models\StoredCard;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\IyzicoHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class IyzicoGateway implements
    PaymentGatewayInterface,
    SupportsQuery,
    SupportsQueryDetailed,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPaymentForm,
    SupportsPreAuth,
    SupportsCapture,
    SupportsThreeD,
    SupportsInstallmentQuery,
    SupportsTokenization,
    SupportsCardList,
    SupportsCardDeletion,
    SupportsRecurring,
    SupportsSettlementQuery,
    SupportsReversal,
    SupportsIyzicoServices,
    SupportsWebhookVerification
{
    private const PATH_INIT_AUTH = '/payment/iyzipos/checkoutform/initialize/auth/ecom';

    private const PATH_INIT_PREAUTH = '/payment/iyzipos/checkoutform/initialize/preauth/ecom';

    private const PATH_RETRIEVE = '/payment/iyzipos/checkoutform/auth/ecom/detail';

    private const PATH_DETAIL = '/payment/detail';

    private const PATH_CANCEL = '/payment/cancel';

    private const PATH_REFUND = '/v2/payment/refund';

    private const PATH_ITEM_REFUND = '/payment/refund';

    private const PATH_POSTAUTH = '/payment/postauth';

    private const PATH_AUTH = '/payment/auth';

    private const PATH_PREAUTH = '/payment/preauth';

    private const PATH_3D_INIT = '/payment/3dsecure/initialize';

    private const PATH_3D_INIT_PREAUTH = '/payment/3dsecure/initialize/preauth';

    private const PATH_3D_AUTH = '/payment/3dsecure/auth';

    private const PATH_3D_AUTH_V2 = '/payment/v2/3dsecure/auth';

    private const PATH_PWI = '/payment/pay-with-iyzico/initialize';

    private const PATH_BIN = '/payment/bin/check';

    private const PATH_INSTALLMENT = '/payment/iyzipos/installment';

    private const PATH_CARD = '/cardstorage/card';

    private const PATH_CARDS = '/cardstorage/cards';

    private HttpClient $http;

    private IyzicoHash $hash;

    private IyzicoClient $client;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $apiKey;

    private string $secretKey;

    private string $locale;

    private string $clientIp;

    private bool $testMode;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->apiKey = $this->required('api_key', 'apiKey');
        $this->secretKey = $this->required('secret_key', 'secretKey');
        $this->locale = strtolower(trim((string) ($this->config['locale'] ?? $this->config['lang'] ?? 'tr'))) ?: 'tr';
        if (!in_array($this->locale, ['tr', 'en'], true)) {
            throw new GatewayException('iyzico locale must be tr or en.');
        }
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? $this->config['clientIp'] ?? '127.0.0.1')) ?: '127.0.0.1';
        $this->testMode = !empty($this->config['test_mode']);

        $endpoints = require __DIR__ . '/Config/endpoints.php';
        $mode = $this->testMode ? 'test' : 'live';

        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($endpoints[$mode] ?? []);
        $this->hash = new IyzicoHash();
        $this->formBuilder = new ThreeDFormBuilder();
        $this->client = new IyzicoClient(
            $this->http,
            $this->hash,
            $this->apiKey,
            $this->secretKey,
            (string) $this->endpoints['api'],
        );
    }

    public function name(): string
    {
        return 'iyzico';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        if (trim((string) $request->mpiTransactionId) !== '') {
            return $this->completeThreeD($request, 'auth');
        }

        if ($request->card !== null || $request->isTokenPayment()) {
            $this->assertNonSecure();

            return $this->directPayment($request, self::PATH_AUTH, PaymentException::class);
        }

        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'auth',
            $request->clientIp,
            $request->customer?->email,
        );

        return $this->pendingForm($form, $request->installment, 'iyzico Checkout Form is ready; collection completes after callback verification.');
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if (trim((string) $request->mpiTransactionId) !== '') {
            $paid = $this->completeThreeD(new PaymentRequest(
                amount: $request->amount,
                currency: $request->currency,
                card: $request->card,
                order: $request->order,
                customer: $request->customer,
                clientIp: $request->clientIp,
                installment: $request->installment,
                transactionId: $request->transactionId,
                eci: $request->eci,
                cavv: $request->cavv,
                mpiTransactionId: $request->mpiTransactionId,
            ), 'preauth');

            return new PreAuthResponse(
                success: $paid->success,
                status: $paid->status,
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

        if ($request->card !== null) {
            $this->assertNonSecure();
            $paid = $this->directPayment(new PaymentRequest(
                amount: $request->amount,
                currency: $request->currency,
                card: $request->card,
                order: $request->order,
                customer: $request->customer,
                clientIp: $request->clientIp,
                installment: $request->installment,
            ), self::PATH_PREAUTH, PaymentException::class);

            return new PreAuthResponse(
                success: $paid->success,
                status: $paid->success ? TransactionStatus::Authorized : $paid->status,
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

        $form = $this->hostedForm(
            $request->amount,
            $request->currency,
            $request->order?->id,
            $request->installment,
            'preauth',
            $request->clientIp,
            $request->customer?->email,
        );
        $pending = $this->pendingForm($form, $request->installment, 'iyzico PreAuth Checkout Form is ready; authorization completes after callback verification.');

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

    public function createPaymentForm(PaymentFormRequest $request, ?int $installment = null, string $txnType = 'auth'): PaymentFormResponse
    {
        $payload = IyzicoPaymentFormRequest::payload(
            $request,
            $this->config,
            $this->locale,
            $this->clientIp,
            $installment ?? (int) ($this->config['installment'] ?? 1),
            $txnType,
        );

        $path = $txnType === 'preauth' ? self::PATH_INIT_PREAUTH : self::PATH_INIT_AUTH;
        $raw = $this->post($path, $payload, PaymentException::class);

        return IyzicoPaymentFormResponse::fromRaw(
            $raw,
            trim($request->order->id),
            $request->amount,
            $this->secretKey,
            $this->hash,
            $this->formBuilder,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $orderId = trim($request->orderId);
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(
                orderId: $orderId,
                amount: $request->amount,
            ));

            return IyzicoCallbackResponse::fromQuery($query, $orderId, $request->amount);
        }

        $callback = IyzicoCallbackRequest::fromVerifyRequest($request);
        $token = $callback->assertToken();
        $raw = $this->post(self::PATH_RETRIEVE, IyzicoApiRequest::retrieveCheckout(
            $this->locale,
            $orderId,
            $token,
        ), VerificationException::class);

        IyzicoCallbackResponse::assertRetrieveSignature($raw, $this->secretKey, $this->hash);
        $query = IyzicoQueryResponse::fromRaw($raw, $orderId);

        return IyzicoCallbackResponse::fromRetrieve($callback, $raw, $orderId, $request->amount, $query);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        return $this->initializeThreeD($request, self::PATH_3D_INIT);
    }

    public function createThreeDPreAuthForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        return $this->initializeThreeD($request, self::PATH_3D_INIT_PREAUTH);
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payload = $request->payload;
        $paymentId = IyzicoJson::stringOrNull($payload['paymentId'] ?? $payload['payment_id'] ?? null);
        $conversationId = IyzicoJson::stringOrNull($payload['conversationId'] ?? $payload['conversation_id'] ?? $request->verifyEnrollmentRequestId);
        $conversationData = IyzicoJson::stringOrNull($payload['conversationData'] ?? $payload['conversation_data'] ?? null) ?? '';
        $mdStatus = IyzicoJson::stringOrNull($payload['mdStatus'] ?? $payload['md_status'] ?? null);
        $status = IyzicoJson::stringOrNull($payload['status'] ?? null);
        $signature = IyzicoJson::stringOrNull($payload['signature'] ?? null);
        if ($signature === null) {
            throw new VerificationException('iyzico 3D callback signature is missing.', $payload);
        }

        $expected = $this->hash->responseSignature([
            $conversationData,
            $conversationId ?? '',
            $mdStatus ?? '',
            $paymentId ?? '',
            $status ?? '',
        ], $this->secretKey);
        if (!$this->hash->verify($expected, $signature)) {
            throw new VerificationException('iyzico 3D callback signature is invalid.', $payload);
        }

        $approved = $mdStatus === '1' && strtolower((string) $status) !== 'failure';
        if ($paymentId === null) {
            throw new VerificationException('iyzico 3D callback paymentId is missing.', $payload);
        }

        return new VerifyResponse(
            success: $approved,
            status: $approved ? 'authenticated' : 'failed',
            mdStatus: $mdStatus,
            eci: IyzicoJson::stringOrNull($payload['eci'] ?? null),
            cavv: IyzicoJson::stringOrNull($payload['cavv'] ?? null),
            mpiTransactionId: $paymentId,
            raw: $payload + [
                'conversationId' => $conversationId,
                'conversationData' => $conversationData,
            ],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $orderId = trim((string) ($request->orderId ?? ''));
        $paymentId = trim($request->transactionId);
        if ($orderId === '' && $paymentId === '') {
            throw new QueryException('orderId or transactionId is required for iyzico.');
        }

        $raw = $this->post(self::PATH_DETAIL, IyzicoApiRequest::retrievePayment(
            $this->locale,
            $orderId !== '' ? $orderId : $paymentId,
            $paymentId !== '' ? $paymentId : null,
            $orderId !== '' ? $orderId : null,
        ), QueryException::class);

        $response = IyzicoQueryResponse::fromRaw($raw, $orderId !== '' ? $orderId : $paymentId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            if (!IyzicoQueryResponse::amountsMatch($response, $request->amount)) {
                throw new QueryException('iyzico query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'iyzico query failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $query = $this->query(new QueryRequest(orderId: $request->orderId));
        $amount = IyzicoQueryResponse::amount($query);
        $refunds = [];
        $refundTotal = 0;
        $items = $query->raw['itemTransactions'] ?? [];
        if (is_array($items)) {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $refundsRaw = $item['refunds'] ?? [];
                if (!is_array($refundsRaw)) {
                    continue;
                }
                foreach ($refundsRaw as $refund) {
                    if (!is_array($refund)) {
                        continue;
                    }
                    $refundAmount = IyzicoJson::amountToMinor($refund['refundPrice'] ?? $refund['price'] ?? null);
                    $refundTotal += $refundAmount ?? 0;
                    $refunds[] = [
                        'referenceNumber' => IyzicoJson::stringOrNull($refund['refundTxId'] ?? $item['paymentTransactionId'] ?? null),
                        'amount' => $refundAmount,
                        'transactionDate' => IyzicoJson::stringOrNull($refund['createdDate'] ?? null),
                    ];
                }
            }
        }

        return new QueryDetailedResponse(
            success: $query->success || $query->status === 'authorized',
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            orderId: $request->orderId,
            status: $query->status,
            transactionAmount: $amount,
            refundTransactionAmount: $refundTotal > 0 ? $refundTotal : null,
            netTransactionAmount: $amount !== null ? $amount - $refundTotal : null,
            refunds: $refunds,
            raw: $query->raw,
            pending: $query->pending,
        );
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $raw = $this->post(self::PATH_CANCEL, IyzicoApiRequest::cancel(
            $this->locale,
            $paymentId,
            $paymentId,
            $request->clientIp ?? $this->clientIp,
        ), CancelException::class);

        $response = IyzicoApiResponse::cancel($raw, $paymentId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'iyzico cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $itemId = trim((string) $request->transactionId);
        if ($itemId !== '') {
            $amount = $request->amount;
            if ($amount === null || $amount <= 0) {
                throw new RefundException('iyzico item refund amount must be greater than 0.');
            }
            $raw = $this->post(self::PATH_ITEM_REFUND, IyzicoApiRequest::itemRefund(
                $this->locale,
                $itemId,
                $itemId,
                $amount,
                $request->currency,
                $request->clientIp ?? $this->clientIp,
            ), RefundException::class);
            $response = IyzicoApiResponse::refund($raw, $itemId);
            if (!$response->success) {
                throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
            }

            return $response;
        }

        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->orderId, RefundException::class);
        $amount = $request->amount;
        if ($amount === null) {
            $sale = $this->lookupSale($paymentId, RefundException::class);
            $amount = $sale['amount'];
        }
        if ($amount <= 0) {
            throw new RefundException('iyzico refund amount must be greater than 0.');
        }

        $raw = $this->post(self::PATH_REFUND, IyzicoApiRequest::refund(
            $this->locale,
            $paymentId,
            $paymentId,
            $amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), RefundException::class);

        $response = IyzicoApiResponse::refund($raw, $paymentId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        if ($request->amount <= 0) {
            throw new RefundException('iyzico refund amount must be greater than 0.');
        }

        $itemId = trim((string) $request->transactionId);
        if ($itemId !== '') {
            $raw = $this->post(self::PATH_ITEM_REFUND, IyzicoApiRequest::itemRefund(
                $this->locale,
                $itemId,
                $itemId,
                $request->amount,
                $request->currency,
                $request->clientIp ?? $this->clientIp,
            ), RefundException::class);
            $response = IyzicoApiResponse::partialRefund($raw, $itemId);
            if (!$response->success) {
                throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
            }

            return $response;
        }

        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->orderId, RefundException::class);
        $raw = $this->post(self::PATH_REFUND, IyzicoApiRequest::refund(
            $this->locale,
            $paymentId,
            $paymentId,
            $request->amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), RefundException::class);

        $response = IyzicoApiResponse::partialRefund($raw, $paymentId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'iyzico refund failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $amount = $request->amount;
        if ($amount < 0) {
            throw new CaptureException('iyzico capture amount must be greater than 0.');
        }
        if ($amount === 0) {
            $sale = $this->lookupSale($paymentId, CaptureException::class);
            $amount = $sale['amount'];
        }

        $raw = $this->post(self::PATH_POSTAUTH, IyzicoApiRequest::capture(
            $this->locale,
            $paymentId,
            $paymentId,
            $amount,
            $request->currency,
            $request->clientIp ?? $this->clientIp,
        ), CaptureException::class);

        $response = IyzicoApiResponse::capture($raw, $paymentId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'iyzico capture failed.', $raw);
        }

        return $response;
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $bin = $this->binNumber($request->card);
        $raw = $this->post(self::PATH_INSTALLMENT, IyzicoApiRequest::installment(
            $this->locale,
            trim((string) ($request->order !== null ? $request->order->id : ($request->transactionId ?? 'installment'))),
            $request->amount,
            $bin,
        ), QueryException::class);

        $success = IyzicoJson::isApiSuccess($raw);
        $vftAmount = null;
        $details = $raw['installmentDetails'][0]['installmentPrices'] ?? [];
        if (is_array($details)) {
            foreach ($details as $price) {
                if (!is_array($price)) {
                    continue;
                }
                if ((int) ($price['installmentNumber'] ?? 0) === $request->installment) {
                    $vftAmount = IyzicoJson::amountToMinor($price['totalPrice'] ?? null);
                    break;
                }
            }
        }

        if (!$success) {
            throw new QueryException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico installment query failed.', $raw);
        }

        return new InstallmentQueryResponse(
            success: true,
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: $vftAmount,
            currency: IyzicoPaymentFormRequest::requireCurrency($request->currency)->value,
            transactionId: IyzicoJson::stringOrNull($raw['conversationId'] ?? null),
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? 'success',
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? 'success',
            raw: $raw,
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $raw = $this->subscriptionRequest('POST', '/v2/subscription/customers?locale=' . $this->locale, $this->subscriptionCustomerPayload($request));
        $reference = IyzicoJson::stringOrNull($raw['data']['referenceCode'] ?? $raw['referenceCode'] ?? null) ?? $request->customerNumber;

        return new CustomerResponse(
            success: IyzicoJson::isApiSuccess($raw),
            customerNumber: $reference,
            alreadyExists: false,
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            raw: $raw,
        );
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $reference = trim($request->customerNumber);
        if ($reference === '') {
            throw new PaymentException('iyzico customer reference is required.');
        }

        $raw = $this->subscriptionRequest(
            'POST',
            '/v2/subscription/customers/' . rawurlencode($reference) . '?locale=' . $this->locale,
            $this->subscriptionCustomerPayload($request),
        );

        return new CustomerResponse(
            success: IyzicoJson::isApiSuccess($raw),
            customerNumber: $reference,
            alreadyExists: true,
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            raw: $raw,
        );
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $customerNumber = trim($request->customerNumber);
        $payload = [
            'locale' => $this->locale,
            'conversationId' => $customerNumber !== '' ? $customerNumber : 'card-' . bin2hex(random_bytes(4)),
            'card' => $this->storageCard($request->card),
        ];
        if ($customerNumber !== '') {
            $payload['cardUserKey'] = $customerNumber;
        } else {
            $payload['email'] = trim((string) ($this->config['buyer']['email'] ?? 'card@example.com'));
            $payload['externalId'] = $payload['conversationId'];
        }

        $raw = $this->post(self::PATH_CARD, $payload, PaymentException::class);
        if (!IyzicoJson::isApiSuccess($raw)) {
            throw new PaymentException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico card storage failed.', $raw);
        }

        return new TokenizeResponse(
            success: true,
            customerNumber: IyzicoJson::stringOrNull($raw['cardUserKey'] ?? null) ?? $customerNumber,
            panCode: IyzicoJson::stringOrNull($raw['cardToken'] ?? null),
            resultCode: 'success',
            resultDetail: 'success',
            raw: $raw,
        );
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        throw new PaymentException('iyzico card storage has no update; delete the card and tokenize again.');
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $customerNumber = trim($request->customerNumber);
        if ($customerNumber === '') {
            throw new PaymentException('iyzico cardUserKey is required to list cards.');
        }

        $raw = $this->post(self::PATH_CARDS, [
            'locale' => $this->locale,
            'conversationId' => $customerNumber,
            'cardUserKey' => $customerNumber,
        ], PaymentException::class);
        if (!IyzicoJson::isApiSuccess($raw)) {
            throw new PaymentException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico card list failed.', $raw);
        }

        $cards = [];
        $details = $raw['cardDetails'] ?? [];
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (!is_array($detail)) {
                    continue;
                }
                $cards[] = new StoredCard(
                    customerNumber: $customerNumber,
                    panCode: IyzicoJson::stringOrNull($detail['cardToken'] ?? null),
                    panMasked: IyzicoJson::stringOrNull($detail['binNumber'] ?? null) !== null
                        ? (string) $detail['binNumber'] . '******' . (string) ($detail['lastFourDigits'] ?? '')
                        : IyzicoJson::stringOrNull($detail['lastFourDigits'] ?? null),
                    expireDate: null,
                    cardHolderName: IyzicoJson::stringOrNull($detail['cardAlias'] ?? null),
                    isActive: true,
                );
            }
        }

        return new ListCardsResponse(
            success: true,
            customerNumber: $customerNumber,
            cards: $cards,
            pageIndex: $request->pageIndex,
            pageSize: $request->pageSize,
            resultCode: 'success',
            resultDetail: 'success',
            raw: $raw,
        );
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $raw = $this->client->call('DELETE', self::PATH_CARD, [
            'locale' => $this->locale,
            'conversationId' => $request->customerNumber,
            'cardUserKey' => $request->customerNumber,
            'cardToken' => $request->panCode,
        ], PaymentException::class);
        if (!IyzicoJson::isApiSuccess($raw)) {
            throw new PaymentException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico card delete failed.', $raw);
        }

        return new DeleteCardResponse(
            success: true,
            customerNumber: $request->customerNumber,
            panCode: $request->panCode,
            resultCode: 'success',
            resultDetail: 'success',
            raw: $raw,
        );
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        $this->assertNonSecure();
        $plan = trim((string) ($this->config['pricing_plan_reference_code'] ?? $this->config['pricingPlanReferenceCode'] ?? ($request->order !== null ? $request->order->id : '')));
        if ($plan === '') {
            throw new RecurringException('iyzico pricingPlanReferenceCode is required for subscription.');
        }

        $payload = [
            'subscriptionInitialStatus' => 'ACTIVE',
            'pricingPlanReferenceCode' => $plan,
            'paymentCard' => $this->paymentCard($request->card),
        ];
        if (trim((string) $request->customerNumber) !== '') {
            $raw = $this->subscriptionRequest('POST', '/v2/subscription/initialize/with-customer?locale=' . $this->locale, [
                'subscriptionInitialStatus' => 'ACTIVE',
                'pricingPlanReferenceCode' => $plan,
                'customerReferenceCode' => $request->customerNumber,
            ]);
        } else {
            $payload['customer'] = $this->subscriptionCustomerFromConfig($request);
            $raw = $this->subscriptionRequest('POST', '/v2/subscription/initialize?locale=' . $this->locale, $payload);
        }

        $success = IyzicoJson::isApiSuccess($raw);
        if (!$success) {
            throw new RecurringException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico subscription initialize failed.', $raw);
        }

        return new PaymentResponse(
            success: true,
            status: TransactionStatus::Paid,
            transactionId: IyzicoJson::stringOrNull($raw['data']['referenceCode'] ?? $raw['referenceCode'] ?? null),
            orderId: $request->order?->id,
            authCode: null,
            rrn: null,
            resultCode: 'success',
            resultDetail: 'success',
            raw: $raw,
            installment: max(1, $request->installmentCount),
        );
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $raw = $this->subscriptionRequest(
            'GET',
            '/v2/subscription/subscriptions?subscriptionReferenceCode=' . rawurlencode($request->batchOrderId) . '&page=1&count=10',
        );
        $items = [];
        $dataItems = $raw['data']['items'] ?? $raw['data'] ?? [];
        if (is_array($dataItems)) {
            foreach ($dataItems as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
        }

        return new RecurringQueryResponse(
            success: IyzicoJson::isApiSuccess($raw),
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            batchOrderId: $request->batchOrderId,
            totalAmount: 0,
            items: $items,
            raw: $raw,
        );
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $status = strtolower(trim((string) $request->status));
        $path = match ($status) {
            'cancel', 'cancelled', 'canceled' => '/v2/subscription/subscriptions/' . rawurlencode($request->batchOrderId) . '/cancel?locale=' . $this->locale,
            'activate', 'active' => '/v2/subscription/subscriptions/' . rawurlencode($request->batchOrderId) . '/activate?locale=' . $this->locale,
            default => '/v2/subscription/subscriptions/' . rawurlencode($request->batchOrderId) . '/upgrade?locale=' . $this->locale,
        };
        $payload = $status === '' || !in_array($status, ['cancel', 'cancelled', 'canceled', 'activate', 'active'], true)
            ? [
                'newPricingPlanReferenceCode' => $request->orderDescription ?? $request->batchOrderId,
                'upgradePeriod' => 'NEXT_PERIOD',
                'useTrial' => false,
                'resetRecurrenceCount' => true,
            ]
            : null;

        $raw = $this->subscriptionRequest('POST', $path, $payload);

        return new RecurringUpdateResponse(
            success: IyzicoJson::isApiSuccess($raw),
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            batchOrderId: $request->batchOrderId,
            raw: $raw,
        );
    }

    public function settlement(SettlementRequest $request): SettlementResponse
    {
        $raw = $this->payoutCompleted($request->startDate);
        $success = IyzicoJson::isApiSuccess($raw);
        if (!$success) {
            throw new SettlementException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico settlement failed.', $raw);
        }

        return new SettlementResponse(
            success: true,
            resultCode: 'success',
            resultDetail: 'success',
            totalCount: is_array($raw['payoutCompletedTransactions'] ?? null) ? count($raw['payoutCompletedTransactions']) : 0,
            totals: [new SettlementTotal('payout', 0, 0, 'TRY')],
            raw: $raw,
        );
    }

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse
    {
        $raw = $this->reportingTransactions($request->startDate, $request->pageIndex);
        $transactions = [];
        $items = $raw['transactions'] ?? $raw['data'] ?? [];
        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item)) {
                    $transactions[] = $item;
                }
            }
        }

        return new SettlementDetailResponse(
            success: IyzicoJson::isApiSuccess($raw),
            resultCode: IyzicoJson::stringOrNull($raw['errorCode'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            resultDetail: IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?? (IyzicoJson::isApiSuccess($raw) ? 'success' : 'failure'),
            pageIndex: $request->pageIndex,
            pageSize: $request->pageSize,
            totalItemCount: count($transactions),
            transactions: $transactions,
            raw: $raw,
        );
    }

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse
    {
        $raw = $this->healthCheck();

        return new OpenBatchResponse(
            success: IyzicoJson::isApiSuccess($raw) || (($raw['status'] ?? '') === 'success'),
            resultCode: IyzicoJson::stringOrNull($raw['status'] ?? null),
            resultDetail: IyzicoJson::stringOrNull($raw['status'] ?? null),
            terminalId: $request?->terminalId,
            batchNo: null,
            totalCount: 0,
            totals: [],
            raw: $raw,
        );
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $paymentId = $this->paymentId($request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, ReversalException::class);
        $raw = $this->post(self::PATH_CANCEL, IyzicoApiRequest::cancel(
            $this->locale,
            $paymentId,
            $paymentId,
            $request->clientIp ?? $this->clientIp,
        ), ReversalException::class);

        $mapped = IyzicoApiResponse::cancel($raw, $paymentId);
        if (!$mapped->success) {
            throw new ReversalException($mapped->resultDetail ?: 'iyzico reversal failed.', $raw);
        }

        return new ReversalResponse(
            success: $mapped->success,
            status: $mapped->status,
            transactionId: $mapped->transactionId,
            orderId: $request->orderId ?? $mapped->orderId,
            authCode: $mapped->authCode,
            rrn: $mapped->rrn,
            resultCode: $mapped->resultCode,
            resultDetail: $mapped->resultDetail,
            raw: $mapped->raw,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function initializeBkm(PaymentFormRequest $request): array
    {
        $payload = IyzicoPaymentFormRequest::payload(
            $request,
            $this->config,
            $this->locale,
            $this->clientIp,
            (int) ($this->config['installment'] ?? 1),
            'auth',
        );
        unset($payload['cardUserKey']);

        return $this->post('/payment/bkm/initialize', $payload, PaymentException::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveBkm(string $token, ?string $conversationId = null): array
    {
        $token = trim($token);
        if ($token === '') {
            throw new QueryException('iyzico BKM token is required.');
        }

        return $this->post('/payment/bkm/auth/detail', [
            'locale' => $this->locale,
            'conversationId' => $conversationId !== null && $conversationId !== '' ? $conversationId : $token,
            'token' => $token,
        ], QueryException::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function addBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array
    {
        return $this->post('/cardstorage/blacklist/card', $this->blacklistCardPayload($cardUserKey, $cardToken, $conversationId), PaymentException::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveBlacklistedCard(string $cardNumber, ?string $conversationId = null): array
    {
        $cardNumber = preg_replace('/\D+/', '', $cardNumber) ?? '';
        if ($cardNumber === '') {
            throw new QueryException('iyzico blacklist retrieve requires cardNumber.');
        }

        $payload = [
            'cardNumber' => $cardNumber,
        ];
        if ($conversationId !== null && $conversationId !== '') {
            $payload['conversationId'] = $conversationId;
        }

        return $this->post('/cardstorage/blacklist/card/retrieve', $this->withLocale($payload), QueryException::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array
    {
        return $this->post('/cardstorage/blacklist/card/inactive', $this->blacklistCardPayload($cardUserKey, $cardToken, $conversationId), PaymentException::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function inquireLoyalty(Card $card, string $currency = 'TRY', ?string $conversationId = null): array
    {
        $paymentCard = $this->paymentCard($card);
        unset($paymentCard['registerCard']);
        $cardNumber = trim((string) ($paymentCard['cardNumber'] ?? ''));
        $cardToken = trim((string) ($paymentCard['cardToken'] ?? ''));
        if ($cardNumber === '' && $cardToken === '') {
            throw new QueryException('iyzico loyalty inquiry requires a card number or stored card token.');
        }

        $payload = [
            'currency' => IyzicoPaymentFormRequest::requireCurrency($currency)->value,
            'paymentCard' => $paymentCard,
        ];
        if ($conversationId !== null && $conversationId !== '') {
            $payload['conversationId'] = $conversationId;
        }

        return $this->post('/payment/loyalty/inquire', $this->withLocale($payload), QueryException::class);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    public function verifyWebhook(array $payload, array $headers = []): array
    {
        $incoming = $this->hash->webhookHeader($headers);
        if ($incoming === '') {
            $incoming = IyzicoJson::stringOrNull($payload['signature'] ?? $payload['X-IYZ-SIGNATURE-V3'] ?? null) ?? '';
        }
        if ($incoming === '') {
            throw new VerificationException('iyzico webhook signature is missing.', $payload);
        }

        $merchantId = trim((string) ($this->config['merchant_id'] ?? $this->config['merchantId'] ?? ''));
        $expected = $this->hash->webhookSignature($payload, $this->secretKey, $merchantId !== '' ? $merchantId : null);
        if (!$this->hash->verify(strtolower($expected), strtolower($incoming))) {
            throw new VerificationException('iyzico webhook signature is invalid.', $payload);
        }

        return $payload;
    }

    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        return $this->post(self::PATH_BIN, IyzicoApiRequest::binCheck(
            $this->locale,
            $conversationId ?: 'bin',
            preg_replace('/\D+/', '', $binNumber) ?? $binNumber,
        ), QueryException::class);
    }

    public function createPayWithIyzicoForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $payload = IyzicoPaymentFormRequest::payload(
            $request,
            $this->config,
            $this->locale,
            $this->clientIp,
            (int) ($this->config['installment'] ?? 1),
            'auth',
        );
        $raw = $this->post(self::PATH_PWI, $payload, PaymentException::class);

        return IyzicoPaymentFormResponse::fromRaw(
            $raw,
            trim($request->order->id),
            $request->amount,
            $this->secretKey,
            $this->hash,
            $this->formBuilder,
        );
    }

    public function createSubMerchant(array $payload): array
    {
        return $this->post('/onboarding/submerchant', $this->withLocale($payload), PaymentException::class);
    }

    public function updateSubMerchant(array $payload): array
    {
        return $this->client->call('PUT', '/onboarding/submerchant', $this->withLocale($payload), PaymentException::class);
    }

    public function retrieveSubMerchant(string $subMerchantExternalId): array
    {
        return $this->post('/onboarding/submerchant/detail', $this->withLocale([
            'subMerchantExternalId' => $subMerchantExternalId,
        ]), QueryException::class);
    }

    public function approveItem(string $paymentTransactionId): array
    {
        return $this->post('/payment/iyzipos/item/approve', $this->withLocale([
            'paymentTransactionId' => $paymentTransactionId,
        ]), PaymentException::class);
    }

    public function disapproveItem(string $paymentTransactionId): array
    {
        return $this->post('/payment/iyzipos/item/disapprove', $this->withLocale([
            'paymentTransactionId' => $paymentTransactionId,
        ]), PaymentException::class);
    }

    public function updatePaymentItem(array $payload): array
    {
        return $this->client->call('PUT', '/payment/item', $this->withLocale($payload), PaymentException::class);
    }

    public function createLink(array $payload): array
    {
        return $this->client->call(
            'POST',
            '/v2/iyzilink/products?locale=' . $this->locale . '&conversationId=' . rawurlencode((string) ($payload['conversationId'] ?? 'link')),
            $payload,
            PaymentException::class,
        );
    }

    public function createFastLink(array $payload): array
    {
        return $this->client->call('POST', '/v2/iyzilink/fast-link/products?locale=' . $this->locale, $payload, PaymentException::class);
    }

    public function updateLink(string $token, array $payload): array
    {
        return $this->client->call('PUT', '/v2/iyzilink/products/' . rawurlencode($token), $payload, PaymentException::class);
    }

    public function updateLinkStatus(string $token, string $status): array
    {
        return $this->client->call(
            'PATCH',
            '/v2/iyzilink/products/' . rawurlencode($token) . '/status/' . rawurlencode($status) . '?locale=' . $this->locale,
            null,
            PaymentException::class,
        );
    }

    public function searchLinks(int $page = 1, int $count = 10): array
    {
        return $this->client->call(
            'GET',
            '/v2/iyzilink/products?locale=' . $this->locale . '&page=' . $page . '&count=' . $count,
            null,
            QueryException::class,
        );
    }

    public function retrieveLink(string $token): array
    {
        return $this->client->call('GET', '/v2/iyzilink/products/' . rawurlencode($token) . '?locale=' . $this->locale, null, QueryException::class);
    }

    public function deleteLink(string $token): array
    {
        return $this->client->call(
            'DELETE',
            '/v2/iyzilink/products/' . rawurlencode($token) . '?locale=' . $this->locale,
            null,
            PaymentException::class,
        );
    }

    public function reportingScroll(?string $transactionDate = null, ?string $conversationId = null): array
    {
        $query = ['documentScrollVoSortingOrder' => 'ASC'];
        if ($conversationId !== null && $conversationId !== '') {
            $query['conversationId'] = $conversationId;
        }
        if ($transactionDate !== null && $transactionDate !== '') {
            $query['transactionDate'] = $transactionDate;
        }

        return $this->client->call(
            'GET',
            '/v2/reporting/payment/scroll-transactions?' . http_build_query($query),
            null,
            QueryException::class,
            true,
            $conversationId !== null && $conversationId !== '' ? ['x-conversation-id' => $conversationId] : [],
        );
    }

    public function reportingTransactions(string $transactionDate, int $page = 1): array
    {
        return $this->client->call(
            'GET',
            '/v2/reporting/payment/transactions?page=' . $page . '&transactionDate=' . rawurlencode($transactionDate),
            null,
            QueryException::class,
        );
    }

    public function reportingPayment(string $paymentId): array
    {
        return $this->client->call(
            'GET',
            '/v2/reporting/payment/details?paymentId=' . rawurlencode($paymentId),
            null,
            QueryException::class,
            true,
            ['x-conversation-id' => $paymentId],
        );
    }

    public function payoutCompleted(string $date): array
    {
        return $this->post('/reporting/settlement/payoutcompleted', ['date' => $date], SettlementException::class);
    }

    public function bouncedPayments(string $date): array
    {
        return $this->post('/reporting/settlement/bounced', ['date' => $date], SettlementException::class);
    }

    public function subscriptionRequest(string $method, string $path, ?array $payload = null): array
    {
        $path = '/' . ltrim($path, '/');
        if (!str_starts_with($path, '/v2/subscription/')) {
            throw new RecurringException('iyzico subscription path must start with /v2/subscription/.');
        }

        return $this->client->call(strtoupper($method), $path, $payload, RecurringException::class);
    }

    public function payPos(string $operation, array $payload): array
    {
        $paths = [
            'get_auth_key' => '/v1/agent/get_auth_key',
            'init_sale_transaction' => '/v1/softpos/init_sale_transaction',
            'init_reversal_transaction' => '/v1/softpos/init_reversal_transaction',
            'check_transaction' => '/v1/softpos/check_transaction',
            'logout' => '/v1/agent/logout',
        ];
        if (!isset($paths[$operation])) {
            throw new PaymentException("iyzico PayPos operation [{$operation}] is not supported.");
        }

        $agent = $operation === 'get_auth_key' || $operation === 'logout';
        $secret = trim((string) ($this->config['paypos_secret_key'] ?? $this->config['payposSecretKey'] ?? ''));
        if ($agent && $secret === '') {
            throw new PaymentException('iyzico PayPos requires config paypos_secret_key.');
        }

        $sessionKey = null;
        if (!$agent) {
            $sessionKey = trim((string) ($payload['session_key'] ?? $payload['sessionKey'] ?? ''));
            if ($sessionKey === '') {
                throw new PaymentException('iyzico PayPos softpos operations require session_key.');
            }
            unset($payload['session_key'], $payload['sessionKey']);
        }

        $defaultBase = $this->testMode ? 'https://pts-api.paynet.com.tr' : 'https://api.paynet.com.tr';
        $base = rtrim((string) ($this->config['paypos_base_url'] ?? $defaultBase), '/');

        return $this->client->payPos(
            $base . $paths[$operation],
            $payload,
            $secret,
            PaymentException::class,
            '2',
            $sessionKey,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array
    {
        return $this->client->call('GET', '/payment/test', null, QueryException::class, false);
    }

    private function initializeThreeD(ThreeDFormRequest $request, string $path): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->verifyEnrollmentRequestId ?? '')));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for iyzico 3D.');
        }
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $callbackUrl = trim($request->successUrl);
        if ($callbackUrl === '' || parse_url($callbackUrl, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException('iyzico 3D successUrl must use HTTPS.');
        }

        $formRequest = new PaymentFormRequest(
            amount: $request->amount,
            order: $request->order ?? new Order($orderId),
            successUrl: $callbackUrl,
            errorUrl: $request->failureUrl,
            currency: $request->currency,
            clientIp: $request->clientIp,
        );
        $price = Currency::toDecimal($request->amount);
        $buyer = IyzicoPaymentFormRequest::buyer($formRequest, $this->config, $this->clientIp);
        $billing = IyzicoPaymentFormRequest::address($formRequest->billingAddress, $this->config['billing_address'] ?? $this->config['billingAddress'] ?? null, $buyer, 'billingAddress');
        $basket = IyzicoPaymentFormRequest::basketItems($formRequest, $this->config, $orderId, $price);
        $shipping = $this->needsShipping($basket)
            ? IyzicoPaymentFormRequest::address($formRequest->shippingAddress, $this->config['shipping_address'] ?? $this->config['shippingAddress'] ?? null, $buyer, 'shippingAddress')
            : null;

        $raw = $this->post($path, IyzicoApiRequest::payment(
            $this->locale,
            $orderId,
            $request->amount,
            $request->amount,
            $request->currency,
            $request->installment,
            $this->paymentCard($request->card),
            $buyer,
            $billing,
            $shipping,
            $basket,
            $callbackUrl,
        ), PaymentException::class);

        if (!IyzicoJson::isApiSuccess($raw)) {
            throw new PaymentException(IyzicoJson::stringOrNull($raw['errorMessage'] ?? null) ?: 'iyzico 3D initialize failed.', $raw);
        }

        $html = IyzicoJson::htmlContent($raw['threeDSHtmlContent'] ?? '');
        if ($html === '') {
            throw new PaymentException('iyzico 3D HTML content is missing.', $raw);
        }

        $paymentId = IyzicoJson::stringOrNull($raw['paymentId'] ?? null) ?? $orderId;

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: null,
            paReq: null,
            md: $paymentId,
            verifyEnrollmentRequestId: $request->verifyEnrollmentRequestId ?: $orderId,
            html: $html,
            fields: [
                'paymentId' => $paymentId,
                'conversationId' => $orderId,
            ],
            raw: $raw,
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function directPayment(PaymentRequest $request, string $path, string $exception): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new $exception('order.id is required for iyzico pay().');
        }
        IyzicoPaymentFormRequest::assertCurrency($request->currency);

        $formRequest = new PaymentFormRequest(
            amount: $request->amount,
            order: $request->order ?? new Order($orderId),
            successUrl: 'https://merchant.example/ok',
            errorUrl: 'https://merchant.example/fail',
            currency: $request->currency,
            clientIp: $request->clientIp,
            customerEmail: $request->customer?->email,
        );
        $price = Currency::toDecimal($request->amount);
        $paidAmount = $request->amount + (int) ($request->surchargeAmount ?? 0);
        $buyer = IyzicoPaymentFormRequest::buyer($formRequest, $this->config, $this->clientIp);
        $billing = IyzicoPaymentFormRequest::address(null, $this->config['billing_address'] ?? $this->config['billingAddress'] ?? null, $buyer, 'billingAddress');
        $basket = IyzicoPaymentFormRequest::basketItems($formRequest, $this->config, $orderId, $price);
        $shipping = $this->needsShipping($basket)
            ? IyzicoPaymentFormRequest::address(null, $this->config['shipping_address'] ?? $this->config['shippingAddress'] ?? null, $buyer, 'shippingAddress')
            : null;

        $raw = $this->post($path, IyzicoApiRequest::payment(
            $this->locale,
            $orderId,
            $request->amount,
            $paidAmount,
            $request->currency,
            $request->installment,
            $this->paymentCardFromRequest($request),
            $buyer,
            $billing,
            $shipping,
            $basket,
        ), $exception);

        return $this->paymentFromRaw($raw, $orderId, $request->installment, $exception);
    }

    private function completeThreeD(PaymentRequest $request, string $txnType): PaymentResponse
    {
        $paymentId = trim((string) $request->mpiTransactionId);
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ($request->transactionId ?? $paymentId)));
        $conversationData = is_string($request->cavv) ? $request->cavv : null;
        IyzicoPaymentFormRequest::assertCurrency($request->currency);
        $legacy = !empty($this->config['threeds_legacy_auth']);
        $path = $legacy ? self::PATH_3D_AUTH : self::PATH_3D_AUTH_V2;
        $raw = $this->post($path, IyzicoApiRequest::completeThreeD(
            $this->locale,
            $orderId,
            $paymentId,
            $request->amount + (int) ($request->surchargeAmount ?? 0),
            $request->currency,
            $conversationData,
            $legacy,
        ), PaymentException::class);

        $response = $this->paymentFromRaw($raw, $orderId, $request->installment, PaymentException::class);
        if ($txnType === 'preauth' && $response->success) {
            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Authorized,
                transactionId: $response->transactionId,
                orderId: $response->orderId,
                authCode: $response->authCode,
                rrn: $response->rrn,
                resultCode: $response->resultCode,
                resultDetail: $response->resultDetail,
                raw: $response->raw,
                installment: $response->installment,
            );
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $raw
     * @param class-string<GatewayException> $exception
     */
    private function paymentFromRaw(array $raw, string $orderId, int $installment, string $exception): PaymentResponse
    {
        $query = IyzicoQueryResponse::fromRaw($raw, $orderId);
        if (!$query->success && $query->status !== 'authorized' && !$query->pending) {
            throw new $exception($query->resultDetail ?: 'iyzico payment failed.', $raw);
        }

        return new PaymentResponse(
            success: $query->success || $query->status === 'authorized',
            status: $query->status === 'authorized' ? TransactionStatus::Authorized : ($query->success ? TransactionStatus::Paid : TransactionStatus::Pending),
            transactionId: IyzicoQueryResponse::transactionId($query),
            orderId: $orderId,
            authCode: IyzicoJson::stringOrNull($raw['authCode'] ?? null),
            rrn: IyzicoJson::stringOrNull($raw['hostReference'] ?? null),
            resultCode: $query->resultCode,
            resultDetail: $query->resultDetail,
            raw: $raw,
            installment: max(1, (int) ($raw['installment'] ?? $installment)),
            vftAmount: max(1, (int) ($raw['installment'] ?? $installment)) > 1 ? IyzicoQueryResponse::amount($query) : null,
            surchargeAmount: IyzicoQueryResponse::surchargeAmount($query),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentCardFromRequest(PaymentRequest $request): array
    {
        if ($request->isTokenPayment()) {
            return [
                'cardUserKey' => (string) $request->customerNumber,
                'cardToken' => (string) $request->panCode,
            ];
        }
        if ($request->card === null) {
            throw new PaymentException('iyzico card payment requires card or stored card token.');
        }

        return $this->paymentCard($request->card);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentCard(Card $card): array
    {
        $number = preg_replace('/\s+/', '', $card->number) ?? $card->number;
        if ($number !== '' && preg_match('/\D/', $number) === 1) {
            $userKey = trim((string) ($this->config['card_user_key'] ?? $this->config['cardUserKey'] ?? ''));
            if ($userKey === '') {
                throw new PaymentException('iyzico stored-card 3D requires config card_user_key.');
            }

            return [
                'cardUserKey' => $userKey,
                'cardToken' => $number,
            ];
        }

        $payload = [
            'cardHolderName' => trim((string) ($card->holderName ?? 'Card Holder')) ?: 'Card Holder',
            'cardNumber' => preg_replace('/\D+/', '', $number) ?? $number,
            'expireYear' => strlen(preg_replace('/\D+/', '', $card->expireYear) ?? '') === 2 ? '20' . $card->expireYear : $card->expireYear,
            'expireMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'cvc' => (string) ($card->cvv ?? ''),
        ];
        if (isset($this->config['register_card'])) {
            $payload['registerCard'] = !empty($this->config['register_card']) ? 1 : 0;
        }

        return $payload;
    }

    /**
     * @return array<string, string>
     */
    private function storageCard(Card $card): array
    {
        return [
            'cardAlias' => trim((string) ($card->holderName ?? 'card')) ?: 'card',
            'cardNumber' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'expireYear' => strlen(preg_replace('/\D+/', '', $card->expireYear) ?? '') === 2 ? '20' . $card->expireYear : $card->expireYear,
            'expireMonth' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'cardHolderName' => trim((string) ($card->holderName ?? 'Card Holder')) ?: 'Card Holder',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionCustomerPayload(CreateCustomerRequest $request): array
    {
        $name = trim($request->name);
        $parts = preg_split('/\s+/', $name);
        if ($parts === false || $parts === []) {
            $parts = [$name];
        }
        $surname = count($parts) > 1 ? (string) array_pop($parts) : $name;
        $first = implode(' ', $parts);
        $address = [
            'address' => $request->address ?: 'Address',
            'contactName' => $name !== '' ? $name : 'Customer',
            'city' => $request->cityName ?: 'Istanbul',
            'country' => 'Turkey',
        ];

        return [
            'name' => $first,
            'surname' => $surname,
            'email' => $request->email ?: 'customer@example.com',
            'gsmNumber' => $request->mobilePhone ?: $request->phone ?: '+905350000000',
            'identityNumber' => $request->customerNumber !== '' ? $request->customerNumber : '11111111111',
            'billingAddress' => $address,
            'shippingAddress' => $address,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionCustomerFromConfig(RecurringRequest $request): array
    {
        $buyer = is_array($this->config['buyer'] ?? null) ? $this->config['buyer'] : [];
        $name = trim((string) ($request->customerName ?? $buyer['name'] ?? 'John'));
        $address = [
            'address' => (string) ($buyer['registrationAddress'] ?? 'Address'),
            'contactName' => $name,
            'city' => (string) ($buyer['city'] ?? 'Istanbul'),
            'country' => (string) ($buyer['country'] ?? 'Turkey'),
        ];

        return [
            'name' => $name,
            'surname' => (string) ($buyer['surname'] ?? 'Doe'),
            'email' => (string) ($buyer['email'] ?? 'customer@example.com'),
            'gsmNumber' => (string) ($buyer['gsmNumber'] ?? '+905350000000'),
            'identityNumber' => (string) ($buyer['identityNumber'] ?? '11111111111'),
            'billingAddress' => $address,
            'shippingAddress' => $address,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function needsShipping(array $items): bool
    {
        foreach ($items as $item) {
            if (($item['itemType'] ?? '') === 'PHYSICAL') {
                return true;
            }
        }

        return false;
    }

    private function binNumber(Card $card): string
    {
        $digits = preg_replace('/\D+/', '', $card->number) ?? '';

        return substr($digits, 0, 8) ?: substr($digits, 0, 6);
    }

    private function assertNonSecure(): void
    {
        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('iyzico non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function withLocale(array $payload): array
    {
        return ['locale' => $this->locale, 'conversationId' => (string) ($payload['conversationId'] ?? 'iyzico')] + $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function blacklistCardPayload(string $cardUserKey, string $cardToken, ?string $conversationId): array
    {
        $cardUserKey = trim($cardUserKey);
        $cardToken = trim($cardToken);
        if ($cardUserKey === '' || $cardToken === '') {
            throw new PaymentException('iyzico blacklist requires cardUserKey and cardToken.');
        }

        $payload = [
            'cardUserKey' => $cardUserKey,
            'cardToken' => $cardToken,
        ];
        if ($conversationId !== null && $conversationId !== '') {
            $payload['conversationId'] = $conversationId;
        }

        return $this->withLocale($payload);
    }

    private function hostedForm(
        int $amount,
        string $currency,
        ?string $orderId,
        int $installment,
        string $txnType,
        ?string $clientIp,
        ?string $customerEmail,
    ): PaymentFormResponse {
        $successUrl = trim((string) ($this->config['success_url'] ?? $this->config['callback_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? $successUrl));
        if ($successUrl === '') {
            throw new PaymentException('iyzico pay() requires config success_url; otherwise use createPaymentForm().');
        }

        $orderId = trim((string) $orderId);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for iyzico pay().');
        }

        return $this->createPaymentForm(new PaymentFormRequest(
            amount: $amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl !== '' ? $errorUrl : $successUrl,
            currency: $currency,
            clientIp: $clientIp,
            customerEmail: $customerEmail,
        ), $installment, $txnType);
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
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
                'token' => $form->fields['token'] ?? null,
            ],
            installment: max(1, $installment),
        );
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, paymentId: string}
     */
    private function lookupSale(string $paymentId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(transactionId: $paymentId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = IyzicoQueryResponse::amount($query);
        if ($amount === null || $amount <= 0) {
            throw new $exception('iyzico sale amount could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'paymentId' => $paymentId,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param class-string<GatewayException> $exception
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, string $exception): array
    {
        return $this->client->call('POST', $path, $payload, $exception);
    }

    /**
     * @param class-string<GatewayException> $exception
     */
    private function paymentId(string $reference, string $exception): string
    {
        $reference = trim($reference);
        if ($reference === '') {
            throw new $exception('paymentId is required for iyzico.');
        }

        if (preg_match('/^\d+$/', $reference) === 1) {
            return $reference;
        }

        try {
            $query = $this->query(new QueryRequest(orderId: $reference));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'iyzico sale could not be queried.', $e->context(), previous: $e);
        }

        $paymentId = IyzicoQueryResponse::transactionId($query);
        if ($paymentId === null) {
            throw new $exception('iyzico paymentId could not be read.', $query->raw);
        }

        return $paymentId;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $apiBase = trim((string) ($this->config['api_base_url'] ?? $this->config['base_url'] ?? ''));
        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
        }

        $this->assertHttps((string) ($endpoints['api'] ?? ''));

        return $endpoints;
    }

    private function required(string $snake, string $camel): string
    {
        $value = trim((string) ($this->config[$snake] ?? $this->config[$camel] ?? ''));
        if ($value === '') {
            throw new GatewayException("iyzico config [{$snake}] is required.");
        }

        return $value;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('iyzico endpoints must use HTTPS.');
        }
    }
}
