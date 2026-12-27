<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\Requests\ApiRequest as VakifKatilimApiRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\CallbackRequest as VakifKatilimCallbackRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\CardStorageRequest as VakifKatilimCardStorageRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\PaymentFormRequest as VakifKatilimPaymentFormRequest;
use OmniPayment\Gateways\VakifKatilim\Requests\ThreeDFormRequest as VakifKatilimThreeDFormRequest;
use OmniPayment\Gateways\VakifKatilim\Responses\ApiResponse as VakifKatilimApiResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\CallbackResponse as VakifKatilimCallbackResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\CardStorageResponse as VakifKatilimCardStorageResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\PaymentFormResponse as VakifKatilimPaymentFormResponse;
use OmniPayment\Gateways\VakifKatilim\Responses\QueryResponse as VakifKatilimQueryResponse;
use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Currency;
use OmniPayment\Support\Hash\VakifKatilimHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class VakifKatilimGateway implements PaymentGatewayInterface, SupportsThreeD, SupportsQuery, SupportsQueryDetailed, SupportsRefund, SupportsPartialRefund, SupportsCancel, SupportsPaymentForm, SupportsPreAuth, SupportsCapture, SupportsTokenization, SupportsCardList, SupportsCardDeletion
{
    private HttpClient $http;

    private VakifKatilimHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $merchantId;

    private string $customerId;

    private string $userName;

    private string $password;

    private string $subMerchantId;

    private string $clientIp;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->merchantId = $this->required('merchant_id', 'merchantId');
        $this->customerId = $this->required('customer_id', 'customerId');
        $this->userName = $this->required('username', 'user_name', 'userName');
        $this->password = $this->required('password');
        $this->subMerchantId = trim((string) ($this->config['sub_merchant_id'] ?? $this->config['subMerchantId'] ?? '0')) ?: '0';
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? '127.0.0.1')) ?: '127.0.0.1';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new VakifKatilimHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'vakif_katilim';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Vakıf Katılım pay().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Vakıf Katılım amount must be greater than 0.');
        }

        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            return $this->provision($request, $orderId);
        }

        $cardGuid = trim((string) ($request->panCode ?? ''));
        $insuranceCard = $request->card !== null && $this->isInsuranceCard($request->card->number);
        if ($cardGuid !== '' || $insuranceCard || ($request->card !== null && !empty($this->config['mail_order']))) {
            return $this->mailOrderSale($request, $orderId, $cardGuid !== '' ? $cardGuid : null);
        }

        if ($request->card !== null && !empty($this->config['allow_non_secure'])) {
            return $this->nonSecureSale($request, $orderId);
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Vakıf Katılım pay() requires config success_url and error_url; otherwise use createThreeDForm() or createPaymentForm().');
        }

        if ($request->card !== null) {
            $form = $this->createThreeDForm(new ThreeDFormRequest(
                amount: $request->amount,
                card: $request->card,
                successUrl: $successUrl,
                failureUrl: $errorUrl,
                currency: $request->currency,
                order: new Order($orderId),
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
                resultDetail: 'Vakıf Katılım 3D Model form is ready; collection completes after verify() and pay() with MD.',
                raw: [
                    'html' => $form->html,
                    'orderId' => $orderId,
                    'amount' => Currency::toDecimal($request->amount),
                    'verifyEnrollmentRequestId' => $form->verifyEnrollmentRequestId,
                ],
                installment: max(1, $request->installment),
            );
        }

        $form = $this->createPaymentForm(new PaymentFormRequest(
            amount: $request->amount,
            order: new Order($orderId),
            successUrl: $successUrl,
            errorUrl: $errorUrl,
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
            resultDetail: 'Vakıf Katılım ortak ödeme form is ready; collection completes after callback verification.',
            raw: [
                'action' => $form->action,
                'fields' => $form->fields,
                'html' => $form->html,
                'orderId' => $form->orderId,
                'amount' => Currency::toDecimal($form->amount),
            ],
            installment: max(1, $request->installment),
        );
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $fields = VakifKatilimPaymentFormRequest::fields(
            $request,
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->password,
            $this->hash,
            $this->salePaymentType(),
        );

        $action = (string) ($this->endpoints['payment'] ?? '');
        $this->assertHttps($action);

        return VakifKatilimPaymentFormResponse::fromFields(
            $action,
            $fields,
            $fields['MerchantOrderId'],
            $request->amount,
            $this->formBuilder,
        );
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        if ($request->payload === []) {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));

            return VakifKatilimCallbackResponse::fromQuery($query, $request->orderId, $request->amount);
        }

        $callback = VakifKatilimCallbackRequest::fromVerifyRequest($request);
        $callback->assertVerified($this->password, trim($request->orderId), $this->hash);

        if (!$callback->isApproved()) {
            return VakifKatilimCallbackResponse::failed($callback, trim($request->orderId));
        }

        if ($callback->needsProvision()) {
            $okUrl = trim((string) ($this->config['success_url'] ?? $callback->raw['OkUrl'] ?? ''));
            $failUrl = trim((string) ($this->config['error_url'] ?? $callback->raw['FailUrl'] ?? ''));
            if ($okUrl === '' || $failUrl === '') {
                throw new VerificationException('Vakıf Katılım provision requires success_url and error_url.', $callback->raw);
            }

            $raw = $this->postApi('ThreeDModelProvisionGate', VakifKatilimApiRequest::provision(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                trim($request->orderId),
                $request->amount,
                1,
                $okUrl,
                $failUrl,
                (string) $callback->md,
                $this->password,
                $this->hash,
                $request->currency,
                $this->salePaymentType(),
            ));
            $provision = VakifKatilimApiResponse::payment($raw, trim($request->orderId));
            if (!$provision->success) {
                throw new VerificationException($provision->resultDetail ?: 'Vakıf Katılım provision failed.', $raw);
            }
        }

        try {
            $query = $this->query(new QueryRequest(
                orderId: $request->orderId,
                amount: $request->amount,
            ));
        } catch (QueryException $e) {
            throw new VerificationException(
                $e->getMessage() ?: 'Vakıf Katılım query did not approve the payment.',
                $e->context(),
                previous: $e,
            );
        }

        return VakifKatilimCallbackResponse::fromCallback($callback, trim($request->orderId), $request->amount, $query);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $payload = VakifKatilimThreeDFormRequest::payload(
            $request,
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $this->password,
            $this->hash,
            $this->salePaymentType(),
        );
        $html = $this->http->post(
            rtrim((string) ($this->endpoints['api'] ?? ''), '/') . '/ThreeDModelPayGate',
            VakifKatilimXml::encode($payload),
            [
                'Content-Type' => 'text/xml; charset=utf-8',
                'Accept' => 'text/html, application/xml, */*',
            ],
        );

        $verifyId = $request->verifyEnrollmentRequestId ?: trim((string) ($request->order !== null ? $request->order->id : ''));
        $looksHtml = stripos($html, '<html') !== false || stripos($html, '<form') !== false;

        return new ThreeDFormResponse(
            enrolled: $looksHtml,
            status: $looksHtml ? 'Y' : 'N',
            acsUrl: null,
            paReq: null,
            md: null,
            verifyEnrollmentRequestId: $verifyId,
            html: $html,
            fields: [],
            raw: ['html' => $html],
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $callback = VakifKatilimCallbackRequest::fromThreeDVerifyRequest($request);
        $callback->assertVerified($this->password, trim($request->verifyEnrollmentRequestId), $this->hash);

        if (!$callback->isApproved()) {
            return new VerifyResponse(
                success: false,
                status: 'failed',
                mdStatus: $callback->responseCode,
                eci: null,
                cavv: null,
                mpiTransactionId: $callback->md,
                raw: $callback->raw,
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? 1,
            );
        }

        if ($callback->md === null) {
            throw new VerificationException('Vakıf Katılım callback MD is missing.', $callback->raw);
        }

        return new VerifyResponse(
            success: true,
            status: 'authenticated',
            mdStatus: $callback->responseCode,
            eci: null,
            cavv: null,
            mpiTransactionId: $callback->md,
            raw: $callback->raw + ['orderId' => $callback->orderId, 'remoteOrderId' => $callback->remoteOrderId],
            amount: $request->amount,
            currency: $request->currency,
            installment: $request->installment ?? 1,
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        if ($request->card === null) {
            throw new PaymentException('Vakıf Katılım preAuth requires card.');
        }

        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Vakıf Katılım preAuth().');
        }

        $card = $request->card;
        $raw = $this->postApi('PreAuthorizaten', VakifKatilimApiRequest::preAuth(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            preg_replace('/\D+/', '', $card->number) ?? $card->number,
            str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            substr($card->expiryYyMm(), 0, 2),
            (string) ($card->cvv ?? ''),
            (string) ($card->holderName ?? 'Card Holder'),
            $request->clientIp ?? $this->clientIp,
            $this->password,
            $this->hash,
            paymentType: $this->salePaymentType(),
        ));
        $response = VakifKatilimApiResponse::preAuth($raw, $orderId);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıf Katılım pre-auth failed.', $raw);
        }

        return $response;
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $startDate = trim((string) ($request->startDate ?? ''));
        $endDate = trim((string) ($request->endDate ?? ''));
        if ($startDate !== '' && $endDate !== '') {
            return $this->queryByDateRange($request, $startDate, $endDate);
        }

        $orderId = $this->orderId($request->orderId, $request->transactionId, QueryException::class);
        $raw = $this->postApi('SelectOrderByMerchantOrderId', VakifKatilimApiRequest::query(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $this->password,
            $this->hash,
        ));

        if (VakifKatilimXml::responseCode($raw) === null && VakifKatilimXml::orderContract($raw) === []) {
            throw new QueryException('Vakıf Katılım query response is unreadable; the result is uncertain.', $raw);
        }

        $response = VakifKatilimQueryResponse::fromRaw($raw, $orderId);
        if (($response->success || $response->status === 'authorized') && $request->amount !== null) {
            $queryAmount = VakifKatilimQueryResponse::amount($response);
            if ($queryAmount !== null && $queryAmount !== $request->amount) {
                throw new QueryException('Vakıf Katılım query amount does not match.', $raw);
            }
        }

        if (!$response->success && !$response->pending && !in_array($response->status, ['authorized', 'cancelled', 'refunded'], true)) {
            throw new QueryException($response->resultDetail ?: 'Vakıf Katılım query failed.', $raw);
        }

        return $response;
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $orderId = trim($request->orderId);
        if ($orderId === '') {
            throw new QueryException('orderId is required for Vakıf Katılım queryDetailed.');
        }

        $raw = $this->postApi('SelectOrder', VakifKatilimApiRequest::query(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $this->password,
            $this->hash,
        ));

        if (VakifKatilimXml::responseCode($raw) === null && VakifKatilimXml::orderContracts($raw) === []) {
            throw new QueryException('Vakıf Katılım order history response is unreadable; the result is uncertain.', $raw);
        }

        $response = VakifKatilimQueryResponse::fromHistory($raw, $orderId);
        if (!$response->success && !$response->pending) {
            throw new QueryException($response->resultDetail ?: 'Vakıf Katılım order history failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CancelException::class);
        $sale = $this->lookupSale($orderId, CancelException::class);
        if ($sale['status'] === 'authorized') {
            $raw = $this->postApi('PreAuthorizationReversal', VakifKatilimApiRequest::preAuthFollowUp(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $this->clientIp,
                $this->password,
                $this->hash,
            ));
        } else {
            $raw = $this->postApi('SaleReversal', VakifKatilimApiRequest::cancel(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $sale['amount'],
                $this->password,
                $this->hash,
                $this->cancelPaymentType(),
            ));
        }
        $response = VakifKatilimApiResponse::cancel($raw, $orderId);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Vakıf Katılım cancel failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        $sale = $this->lookupSale($orderId, RefundException::class);
        $amount = $request->amount ?? $sale['amount'];
        if ($amount <= 0) {
            throw new RefundException('Vakıf Katılım refund amount must be greater than 0.');
        }
        if ($amount !== $sale['amount']) {
            throw new RefundException('Vakıf Katılım full refund amount must match the remaining sale amount.');
        }

        if ($sale['status'] === 'authorized') {
            $raw = $this->postApi('PreAuthorizationDrawBack', VakifKatilimApiRequest::preAuthFollowUp(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $this->clientIp,
                $this->password,
                $this->hash,
            ));
        } else {
            $raw = $this->postApi('DrawBack', VakifKatilimApiRequest::refund(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $amount,
                $this->password,
                $this->hash,
            ));
        }
        $response = VakifKatilimApiResponse::refund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıf Katılım refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = $this->orderId($request->orderId, $request->referenceTransactionId, RefundException::class);
        if ($request->amount <= 0) {
            throw new RefundException('Vakıf Katılım refund amount must be greater than 0.');
        }
        $sale = $this->lookupSale($orderId, RefundException::class);
        if ($sale['status'] === 'authorized') {
            throw new RefundException('Vakıf Katılım authorized pre-auth must be refunded with refund().');
        }
        if ($request->amount >= $sale['amount']) {
            throw new RefundException('Vakıf Katılım partial refund amount must be less than the remaining sale amount.');
        }

        $raw = $this->postApi('PartialDrawBack', VakifKatilimApiRequest::refund(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $sale['remoteOrderId'],
            $request->amount,
            $this->password,
            $this->hash,
        ));
        $response = VakifKatilimApiResponse::partialRefund($raw, $orderId);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıf Katılım partial refund failed.', $raw);
        }

        return $response;
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        throw new TokenizationException('Vakıf Katılım card storage has no customer create; use tokenize().');
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        throw new TokenizationException('Vakıf Katılım card storage has no customer update.');
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $customerNumber = $this->storageCustomerNumber($request->customerNumber);
        $raw = $this->postApi('CardSave', VakifKatilimCardStorageRequest::save(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $request->card,
            $this->password,
            $this->hash,
        ), 'VPosCardDataContract');
        $response = VakifKatilimCardStorageResponse::tokenize($raw, $customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıf Katılım card storage failed.', $raw);
        }

        return $response;
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        throw new TokenizationException('Vakıf Katılım card storage has no update; delete the card and tokenize again.');
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $customerNumber = $this->storageCustomerNumber($request->customerNumber);
        $cardGuid = trim((string) ($request->panCode ?? ''));
        if ($cardGuid !== '') {
            $raw = $this->postApi('CardSelect', VakifKatilimCardStorageRequest::select(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $cardGuid,
                $this->password,
                $this->hash,
            ), 'VPosCardDataContract');
        } else {
            $end = new \DateTimeImmutable('now');
            $begin = $end->modify('-90 days');
            $raw = $this->postApi('CardSelectAll', VakifKatilimCardStorageRequest::selectAll(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $begin->format('Y-m-d\TH:i:s.000'),
                $end->format('Y-m-d\TH:i:s.000'),
                $this->password,
                $this->hash,
            ), 'VPosCardDataContract');
        }

        $response = VakifKatilimCardStorageResponse::list($raw, $customerNumber, $request->pageIndex, $request->pageSize);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıf Katılım card list failed.', $raw);
        }

        return $response;
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $customerNumber = $this->storageCustomerNumber($request->customerNumber);
        $cardGuid = trim($request->panCode);
        $raw = $this->postApi('CardDelete', VakifKatilimCardStorageRequest::select(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $cardGuid,
            $this->password,
            $this->hash,
        ), 'VPosCardDataContract');
        $response = VakifKatilimCardStorageResponse::delete($raw, $customerNumber, $cardGuid);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıf Katılım card delete failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $orderId = $this->orderId(null, $request->referenceTransactionId !== '' ? $request->referenceTransactionId : (string) $request->transactionId, CaptureException::class);
        $sale = $this->lookupSale($orderId, CaptureException::class);
        if ($request->amount <= 0) {
            throw new CaptureException('Vakıf Katılım capture amount must be greater than 0.');
        }
        if ($request->amount > $sale['amount']) {
            throw new CaptureException('Vakıf Katılım capture amount cannot exceed the authorized amount.');
        }
        if ($request->amount < $sale['amount']) {
            $raw = $this->postApi('PreAuthorizationPartialClose', VakifKatilimApiRequest::preAuthFollowUp(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $request->clientIp ?? $this->clientIp,
                $this->password,
                $this->hash,
                $request->amount,
            ));
        } else {
            $raw = $this->postApi('PreAuthorizationClose', VakifKatilimApiRequest::capture(
                $this->merchantId,
                $this->customerId,
                $this->userName,
                $this->subMerchantId,
                $orderId,
                $sale['remoteOrderId'],
                $request->clientIp ?? $this->clientIp,
                $this->password,
                $this->hash,
            ));
        }
        $response = VakifKatilimApiResponse::capture($raw, $orderId);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Vakıf Katılım capture failed.', $raw);
        }

        return $response;
    }

    private function provision(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $okUrl = trim((string) ($this->config['success_url'] ?? ''));
        $failUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($okUrl === '' || $failUrl === '') {
            throw new PaymentException('Vakıf Katılım 3D provision requires config success_url and error_url.');
        }

        $raw = $this->postApi('ThreeDModelProvisionGate', VakifKatilimApiRequest::provision(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $request->amount,
            $request->installment,
            $okUrl,
            $failUrl,
            (string) $request->mpiTransactionId,
            $this->password,
            $this->hash,
            $request->currency,
            $this->salePaymentType(),
        ));
        $response = VakifKatilimApiResponse::payment($raw, $orderId);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıf Katılım 3D provision failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postApi(string $path, array $payload, string $root = 'VPosMessageContract'): array
    {
        $rawXml = $this->http->post(
            rtrim((string) ($this->endpoints['api'] ?? ''), '/') . '/' . $path,
            VakifKatilimXml::encode($payload, $root),
            [
                'Content-Type' => 'text/xml; charset=utf-8',
                'Accept' => 'application/xml, text/xml, */*',
            ],
        );
        $decoded = VakifKatilimXml::decode($rawXml);
        if ($decoded === null) {
            return ['_unreadable' => true, '_body' => $rawXml];
        }

        return $decoded;
    }

    /**
     * @param class-string<GatewayException> $exception
     * @return array{amount: int, remoteOrderId: string, status: string}
     */
    private function lookupSale(string $orderId, string $exception): array
    {
        try {
            $query = $this->query(new QueryRequest(orderId: $orderId));
        } catch (QueryException $e) {
            throw new $exception($e->getMessage() ?: 'Vakıf Katılım sale could not be queried.', $e->context(), previous: $e);
        }

        $amount = VakifKatilimQueryResponse::amount($query);
        $remoteOrderId = VakifKatilimQueryResponse::remoteOrderId($query);
        if ($amount === null || $amount <= 0 || $remoteOrderId === null) {
            throw new $exception('Vakıf Katılım sale identifiers could not be read.', $query->raw);
        }

        return [
            'amount' => $amount,
            'remoteOrderId' => $remoteOrderId,
            'status' => (string) ($query->status ?? ''),
        ];
    }

    private function mailOrderSale(PaymentRequest $request, string $orderId, ?string $cardGuid): PaymentResponse
    {
        $card = $request->card;
        $cardNumber = null;
        $expireMonth = null;
        $expireYear = null;
        $cvv = null;
        $holderName = null;
        $identityTaxNumber = null;

        if ($card !== null) {
            $holderName = (string) ($card->holderName ?? 'Card Holder');
            if ($this->isInsuranceCard($card->number)) {
                $cardNumber = trim($card->number);
                $identityTaxNumber = trim((string) ($this->config['identity_tax_number'] ?? ''));
                if ($identityTaxNumber === '') {
                    throw new PaymentException('Vakıf Katılım insurance mail order requires config identity_tax_number.');
                }
            } else {
                $cardNumber = preg_replace('/\D+/', '', $card->number) ?? $card->number;
                $expireMonth = str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT);
                $expireYear = substr($card->expiryYyMm(), 0, 2);
                $cvv = (string) ($card->cvv ?? '');
            }
        } elseif ($cardGuid === null) {
            throw new PaymentException('Vakıf Katılım mail order requires CardGuid or card.');
        }

        $raw = $this->postApi('MailOrderSale', VakifKatilimApiRequest::mailOrder(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            $request->clientIp ?? $this->clientIp,
            $this->password,
            $this->hash,
            $cardGuid,
            $cardNumber,
            $expireMonth,
            $expireYear,
            $cvv,
            $holderName,
            $identityTaxNumber,
            $this->salePaymentType(),
        ));
        $response = VakifKatilimApiResponse::payment($raw, $orderId);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıf Katılım mail order failed.', $raw);
        }

        return $response;
    }

    private function nonSecureSale(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $card = $request->card;
        if ($card === null) {
            throw new PaymentException('Vakıf Katılım non-secure sale requires card.');
        }

        $raw = $this->postApi('Non3DPayGate', VakifKatilimApiRequest::nonSecure(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $orderId,
            $request->amount,
            $request->currency,
            $request->installment,
            preg_replace('/\D+/', '', $card->number) ?? $card->number,
            str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            substr($card->expiryYyMm(), 0, 2),
            (string) ($card->cvv ?? ''),
            (string) ($card->holderName ?? 'Card Holder'),
            $request->clientIp ?? $this->clientIp,
            $this->password,
            $this->hash,
            $this->salePaymentType(),
        ));
        $response = VakifKatilimApiResponse::payment($raw, $orderId);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıf Katılım non-secure sale failed.', $raw);
        }

        return $response;
    }

    private function queryByDateRange(QueryRequest $request, string $startDate, string $endDate): QueryResponse
    {
        $start = $this->queryDate($startDate);
        $end = $this->queryDate($endDate);
        if ($start > $end) {
            throw new QueryException('Vakıf Katılım startDate cannot be after endDate.');
        }
        if ($start->diff($end)->days > 90) {
            throw new QueryException('Vakıf Katılım SelectOrder date range cannot exceed 90 days.');
        }

        $orderId = trim((string) ($request->orderId ?? $request->transactionId));
        $raw = $this->postApi('SelectOrder', VakifKatilimApiRequest::selectOrder(
            $this->merchantId,
            $this->customerId,
            $this->userName,
            $this->subMerchantId,
            $start->format('Y-m-d'),
            $end->format('Y-m-d'),
            $this->password,
            $this->hash,
            $request->amount,
            $request->authCode,
            $orderId !== '' ? $orderId : null,
        ));

        if (VakifKatilimXml::responseCode($raw) === null && VakifKatilimXml::orderContracts($raw) === []) {
            throw new QueryException('Vakıf Katılım query response is unreadable; the result is uncertain.', $raw);
        }

        $code = VakifKatilimXml::responseCode($raw);
        $contracts = VakifKatilimXml::orderContracts($raw);
        if ($code !== '00') {
            throw new QueryException(VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null) ?: 'Vakıf Katılım query failed.', $raw);
        }

        if ($contracts === []) {
            return new QueryResponse(
                success: true,
                resultCode: $code,
                resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
                transactions: [],
                raw: $raw,
                pending: false,
                status: 'paid',
            );
        }

        return VakifKatilimQueryResponse::fromRaw($raw, $orderId);
    }

    private function queryDate(string $value): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new QueryException('Vakıf Katılım startDate and endDate must be valid dates.');
        }
    }

    private function salePaymentType(): string
    {
        return trim((string) ($this->config['payment_type'] ?? '1')) === '2' ? '2' : '1';
    }

    private function cancelPaymentType(): string
    {
        return $this->salePaymentType() === '2' ? '3' : '1';
    }

    private function isInsuranceCard(string $number): bool
    {
        return preg_match('/^\d{6}\*\d{4}$/', trim($number)) === 1;
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    private function resolveEndpoints(array $endpoints): array
    {
        $paymentUrl = trim((string) ($this->config['payment_url'] ?? ''));
        $apiBase = trim((string) ($this->config['api_base_url'] ?? ''));
        if ($paymentUrl !== '') {
            $endpoints['payment'] = $paymentUrl;
        }
        if ($apiBase !== '') {
            $endpoints['api'] = rtrim($apiBase, '/');
        }
        foreach (['payment', 'api'] as $key) {
            $this->assertHttps((string) ($endpoints[$key] ?? ''));
        }

        return $endpoints;
    }

    private function storageCustomerNumber(string $customerNumber): string
    {
        $resolved = trim($customerNumber);

        return $resolved !== '' ? $resolved : $this->customerId;
    }

    private function required(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($this->config[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        throw new GatewayException('Vakıf Katılım config [' . $keys[0] . '] is required.');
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
            throw new $exception('orderId is required for Vakıf Katılım.');
        }

        return $fallback;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Vakıf Katılım endpoints must use HTTPS.');
        }
    }
}
