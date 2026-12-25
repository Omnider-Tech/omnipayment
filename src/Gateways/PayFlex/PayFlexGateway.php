<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsAgriculture;
use OmniPayment\Contracts\SupportsCampaignQuery;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsCardVerification;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPoints;
use OmniPayment\Contracts\SupportsRecurring;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Contracts\SupportsSettlementQuery;
use OmniPayment\Contracts\SupportsSubMerchant;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Exceptions\AgricultureException;
use OmniPayment\Exceptions\CampaignException;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\CardVerificationException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\PointException;
use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Exceptions\SettlementException;
use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Vakifbank\Requests\AgricultureRequest as VakifbankAgricultureRequest;
use OmniPayment\Gateways\Vakifbank\Requests\CallbackRequest as VakifbankCallbackRequest;
use OmniPayment\Gateways\Vakifbank\Requests\CampaignRequest as VakifbankCampaignRequest;
use OmniPayment\Gateways\Vakifbank\Requests\CardStorageRequest as VakifbankCardStorageRequest;
use OmniPayment\Gateways\Vakifbank\Requests\CardVerificationRequest as VakifbankCardVerificationRequest;
use OmniPayment\Gateways\Vakifbank\Requests\EnrollmentRequest as VakifbankEnrollmentRequest;
use OmniPayment\Gateways\Vakifbank\Requests\PointRequest as VakifbankPointRequest;
use OmniPayment\Gateways\Vakifbank\Requests\RecurringRequest as VakifbankRecurringRequest;
use OmniPayment\Gateways\Vakifbank\Requests\InstallmentRequest as VakifbankInstallmentRequest;
use OmniPayment\Gateways\Vakifbank\Requests\PaymentRequest as VakifbankPaymentRequest;
use OmniPayment\Gateways\Vakifbank\Requests\QueryRequest as VakifbankQueryRequest;
use OmniPayment\Gateways\Vakifbank\Requests\RefundRequest as VakifbankRefundRequest;
use OmniPayment\Gateways\Vakifbank\Requests\SettlementRequest as VakifbankSettlementRequest;
use OmniPayment\Gateways\Vakifbank\Responses\AgricultureResponse as VakifbankAgricultureResponse;
use OmniPayment\Gateways\Vakifbank\Responses\CallbackResponse as VakifbankCallbackResponse;
use OmniPayment\Gateways\Vakifbank\Responses\CampaignResponse as VakifbankCampaignResponse;
use OmniPayment\Gateways\Vakifbank\Responses\CardStorageResponse as VakifbankCardStorageResponse;
use OmniPayment\Gateways\Vakifbank\Responses\CardVerificationResponse as VakifbankCardVerificationResponse;
use OmniPayment\Gateways\Vakifbank\Responses\EnrollmentResponse as VakifbankEnrollmentResponse;
use OmniPayment\Gateways\Vakifbank\Responses\PointResponse as VakifbankPointResponse;
use OmniPayment\Gateways\Vakifbank\Responses\RecurringResponse as VakifbankRecurringResponse;
use OmniPayment\Gateways\Vakifbank\Responses\InstallmentResponse as VakifbankInstallmentResponse;
use OmniPayment\Gateways\Vakifbank\Responses\PaymentResponse as VakifbankPaymentResponse;
use OmniPayment\Gateways\Vakifbank\Responses\QueryResponse as VakifbankQueryResponse;
use OmniPayment\Gateways\Vakifbank\Responses\RefundResponse as VakifbankRefundResponse;
use OmniPayment\Gateways\Vakifbank\Responses\SettlementResponse as VakifbankSettlementResponse;
use OmniPayment\Models\Request\AgricultureCardRequest;
use OmniPayment\Models\Request\AgricultureFlexRefundRequest;
use OmniPayment\Models\Request\AgricultureFlexSaleRequest;
use OmniPayment\Models\Request\AgricultureSaleRequest;
use OmniPayment\Models\Request\CampaignQueryRequest;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CardVerificationRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\OpenBatchRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PointQueryRequest;
use OmniPayment\Models\Request\PointSaleRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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
use OmniPayment\Models\Response\AgricultureLimitResponse;
use OmniPayment\Models\Response\AgriculturePlanResponse;
use OmniPayment\Models\Response\CampaignQueryResponse;
use OmniPayment\Models\Response\CancelResponse;
use OmniPayment\Models\Response\CardVerificationResponse;
use OmniPayment\Models\Response\CaptureResponse;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\OpenBatchResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PointQueryResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RecurringQueryResponse;
use OmniPayment\Models\Response\RecurringUpdateResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ReversalResponse;
use OmniPayment\Models\Response\SettlementDetailResponse;
use OmniPayment\Models\Response\SettlementResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Support\Hash\PayFlexHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

class PayFlexGateway extends PayFlexBase implements
    PaymentGatewayInterface,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsQuery,
    SupportsCapture,
    SupportsPreAuth,
    SupportsThreeD,
    SupportsTokenization,
    SupportsCardDeletion,
    SupportsCardList,
    SupportsInstallmentQuery,
    SupportsReversal,
    SupportsSettlementQuery,
    SupportsPoints,
    SupportsAgriculture,
    SupportsRecurring,
    SupportsSubMerchant,
    SupportsCardVerification,
    SupportsCampaignQuery
{
    private PayFlexHash $hash;

    private ThreeDFormBuilder $threeDFormBuilder;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        array $config,
        array $options = [],
        private readonly string $bank = 'vakifbank',
        private readonly string $gatewayName = 'vakifbank',
    ) {
        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($config['test_mode']) ? 'test' : 'live';
        $bankCatalog = $catalog['banks'][$this->bank] ?? [];
        if ($bankCatalog === []) {
            throw new GatewayException("Unknown PayFlex bank [{$this->bank}].");
        }

        $timeout = (float) ($config['timeout'] ?? $options['timeout'] ?? 30);
        parent::__construct(
            $config,
            new HttpClient($options + ['timeout' => $timeout]),
            $this->resolveEndpoints($bankCatalog, $mode, $config),
        );

        $this->hash = new PayFlexHash($this->merchantId(), $this->password());
        $this->threeDFormBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return $this->gatewayName;
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankPaymentRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank payment failed.', $raw);
        }

        return $response;
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $raw = $this->sendVpos(VakifbankInstallmentRequest::vftSearch(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankInstallmentResponse::fromVftSearch(
            $raw,
            $request->installment,
            $request->amount,
            $request->currency,
        );
        if (!$response->success) {
            throw new QueryException($response->resultDetail ?: 'Vakıfbank VFTSearch failed.', $raw);
        }

        return $response;
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankInstallmentRequest::vftSale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank VFTSale failed.', $raw);
        }

        return $response;
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $raw = $this->sendVpos(VakifbankPaymentRequest::auth(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = VakifbankPaymentResponse::preAuth($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank pre-auth failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $raw = $this->sendVpos(VakifbankRefundRequest::capture(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankPaymentResponse::capture($raw);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Vakıfbank capture failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $raw = $this->sendVpos(VakifbankRefundRequest::refund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankRefundResponse::fromVpos($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıfbank refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $raw = $this->sendVpos(VakifbankRefundRequest::partialRefund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankRefundResponse::partial($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıfbank partial refund failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $raw = $this->sendVpos(VakifbankRefundRequest::cancel(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankPaymentResponse::cancel($raw);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'Vakıfbank cancel failed.', $raw);
        }

        return $response;
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $raw = $this->sendVpos(VakifbankRefundRequest::reversal(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = VakifbankPaymentResponse::reversal($raw);
        if (!$response->success) {
            throw new ReversalException($response->resultDetail ?: 'Vakıfbank reversal failed.', $raw);
        }

        return $response;
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $xml = VakifbankQueryRequest::toXml($request, $this->merchantId(), $this->password());
        $rawXml = $this->http->postPrmstr($this->endpoint('search'), $xml);
        $raw = $this->parseXml($rawXml);
        $response = VakifbankQueryResponse::fromSearch($raw);

        if (!$response->success) {
            throw new QueryException($response->resultDetail ?: 'Vakıfbank query failed.', $raw);
        }

        return $response;
    }

    public function settlement(SettlementRequest $request): SettlementResponse
    {
        $raw = $this->sendUi(
            'settlement',
            VakifbankSettlementRequest::settlement($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankSettlementResponse::summary($raw);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'Vakıfbank settlement failed.', $raw);
        }

        return $response;
    }

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse
    {
        $raw = $this->sendUi(
            'settlement_detail',
            VakifbankSettlementRequest::detail($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankSettlementResponse::detail($raw, $request->pageIndex, $request->pageSize);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'Vakıfbank settlement detail failed.', $raw);
        }

        return $response;
    }

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse
    {
        $request ??= new OpenBatchRequest();
        $raw = $this->sendUi(
            'open_batch',
            VakifbankSettlementRequest::openBatch($request, $this->merchantId(), $this->password(), $this->terminalNo()),
        );
        $response = VakifbankSettlementResponse::openBatch($raw);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'Vakıfbank open batch query failed.', $raw);
        }

        return $response;
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $verifyId = $request->verifyEnrollmentRequestId ?: bin2hex(random_bytes(16));
        $fields = VakifbankEnrollmentRequest::toForm(
            $request,
            $this->merchantId(),
            $this->password(),
            $verifyId,
            $this->merchantType(),
            $this->subMerchantId(),
        );

        $rawXml = $this->http->postForm($this->endpoint('enrollment'), $fields);
        $raw = $this->parseXml($rawXml);

        return VakifbankEnrollmentResponse::fromMpi($raw, $verifyId, $this->threeDFormBuilder);
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $callback = VakifbankCallbackRequest::fromVerifyRequest($request);

        return VakifbankCallbackResponse::verify(
            $request,
            $callback,
            $this->hash,
            $this->merchantId(),
        );
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $raw = $this->sendUi(
            'create_customer',
            VakifbankCardStorageRequest::createCustomer($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankCardStorageResponse::customer($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank customer create failed.', $raw);
        }

        return $response;
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $raw = $this->sendUi(
            'edit_customer',
            VakifbankCardStorageRequest::editCustomer($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankCardStorageResponse::updatedCustomer($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank customer update failed.', $raw);
        }

        return $response;
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $raw = $this->sendUi(
            'create_customer_pan',
            VakifbankCardStorageRequest::createCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankCardStorageResponse::tokenize($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank card storage failed.', $raw);
        }

        return $response;
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        $raw = $this->sendUi(
            'edit_customer_pan',
            VakifbankCardStorageRequest::editCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankCardStorageResponse::tokenize($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank card update failed.', $raw);
        }

        return $response;
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $raw = $this->sendUi(
            'delete_customer_pan',
            VakifbankCardStorageRequest::deleteCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankCardStorageResponse::delete($raw, $request->customerNumber, $request->panCode);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank card delete failed.', $raw);
        }

        return $response;
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $xml = VakifbankCardStorageRequest::searchCustomerPan(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->merchantType(),
        );
        $rawXml = $this->http->postSoap(
            $this->endpoint('merchant_services'),
            $xml,
            'PayFlexVPosUIServerWebService/SearchCustomerPan',
        );
        $response = VakifbankCardStorageResponse::list(
            $this->parseXml($rawXml),
            $request->customerNumber,
            $request->pageIndex,
            $request->pageSize,
        );
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'Vakıfbank card list failed.', $response->raw);
        }

        return $response;
    }

    public function verifyCard(CardVerificationRequest $request): CardVerificationResponse
    {
        $raw = $this->sendVpos(VakifbankCardVerificationRequest::toFields(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankCardVerificationResponse::fromVpos($raw);
        if (!$response->success) {
            throw new CardVerificationException($response->resultDetail ?: 'Vakıfbank CardTest failed.', $response->raw);
        }

        return $response;
    }

    public function queryCampaigns(?CampaignQueryRequest $request = null): CampaignQueryResponse
    {
        $raw = $this->sendVpos(VakifbankCampaignRequest::search(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankCampaignResponse::fromSearch($raw);
        if (!$response->success) {
            throw new CampaignException($response->resultDetail ?: 'Vakıfbank CampaignSearch failed.', $raw);
        }

        return $response;
    }

    public function queryPoints(PointQueryRequest $request): PointQueryResponse
    {
        $raw = $this->sendVpos(VakifbankPointRequest::search(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankPointResponse::fromSearch($raw);
        if (!$response->success) {
            throw new PointException($response->resultDetail ?: 'Vakıfbank PointSearch failed.', $raw);
        }

        return $response;
    }

    public function payWithPoints(PointSaleRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankPointRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank PointSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureSale(AgricultureSaleRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankAgricultureRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank TKSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureFlexSale(AgricultureFlexSaleRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankAgricultureRequest::flexSale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank TKFlexSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureLimit(AgricultureCardRequest $request): AgricultureLimitResponse
    {
        $raw = $this->sendVpos(VakifbankAgricultureRequest::cardQuery(
            'TKLimitSearch',
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankAgricultureResponse::limits($raw);
        if (!$response->success) {
            throw new AgricultureException($response->resultDetail ?: 'Vakıfbank TKLimitSearch failed.', $raw);
        }

        return $response;
    }

    public function agriculturePlan(AgricultureCardRequest $request): AgriculturePlanResponse
    {
        $raw = $this->sendVpos(VakifbankAgricultureRequest::cardQuery(
            'TKPlanSearch',
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankAgricultureResponse::plans($raw);
        if (!$response->success) {
            throw new AgricultureException($response->resultDetail ?: 'Vakıfbank TKPlanSearch failed.', $raw);
        }

        return $response;
    }

    public function agricultureFlexRefund(AgricultureFlexRefundRequest $request): RefundResponse
    {
        $raw = $this->sendVpos(VakifbankAgricultureRequest::flexRefund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = VakifbankRefundResponse::fromVpos($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'Vakıfbank agriculture flex refund failed.', $raw);
        }

        return $response;
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(VakifbankRecurringRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = VakifbankPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Vakıfbank recurring sale failed.', $raw);
        }

        return $response;
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $raw = $this->sendUi(
            'search_batch',
            VakifbankRecurringRequest::query($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankRecurringResponse::query($raw);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'Vakıfbank recurring query failed.', $raw);
        }

        return $response;
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $raw = $this->sendUi(
            'edit_batch',
            VakifbankRecurringRequest::update($request, $this->merchantId(), $this->password()),
        );
        $response = VakifbankRecurringResponse::update($raw);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'Vakıfbank recurring update failed.', $raw);
        }

        return $response;
    }

    /**
     * @param array<string, string>|string $fields
     * @return array<string, mixed>
     */
    private function sendVpos(array|string $fields): array
    {
        $xml = is_array($fields) ? $this->toVposXml($this->withSubMerchant($fields)) : $this->withSubMerchantXml($fields);
        $rawXml = $this->http->postPrmstr($this->endpoint('vpos'), $xml);

        return $this->parseXml($rawXml);
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private function withSubMerchant(array $fields): array
    {
        $type = $this->merchantType();
        if ($type === null) {
            return $fields;
        }

        $fields['MerchantType'] = (string) $type;
        if ($type === 2) {
            $fields['HostSubMerchantId'] = $this->requireSubMerchantId();
        }

        return $fields;
    }

    private function withSubMerchantXml(string $xml): string
    {
        $type = $this->merchantType();
        if ($type === null) {
            return $xml;
        }

        $extra = '<MerchantType>' . $type . '</MerchantType>';
        if ($type === 2) {
            $extra .= '<HostSubMerchantId>' . htmlspecialchars($this->requireSubMerchantId(), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</HostSubMerchantId>';
        }

        return str_replace('</VposRequest>', $extra . '</VposRequest>', $xml);
    }

    private function merchantType(): ?int
    {
        if (!isset($this->config['merchant_type']) || $this->config['merchant_type'] === '' || $this->config['merchant_type'] === null) {
            return null;
        }

        $type = (int) $this->config['merchant_type'];

        return in_array($type, [1, 2], true) ? $type : null;
    }

    private function subMerchantId(): ?string
    {
        $id = trim((string) ($this->config['sub_merchant_id'] ?? ''));

        return $id === '' ? null : $id;
    }

    private function requireSubMerchantId(): string
    {
        $id = $this->subMerchantId();
        if ($id === null) {
            throw new PaymentException('Vakıfbank MerchantType 2 requires sub_merchant_id.');
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function sendUi(string $endpoint, string $xml): array
    {
        $rawXml = $this->http->postPrmstr($this->endpoint($endpoint), $xml);

        return $this->parseXml($rawXml);
    }

    private function endpoint(string $name): string
    {
        $url = trim((string) ($this->endpoints[$name] ?? ''));
        if ($url === '') {
            throw new GatewayException("PayFlex endpoint [{$name}] is not configured for [{$this->gatewayName}].");
        }

        return $url;
    }

    /**
     * @param array<string, mixed> $bankCatalog
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    private function resolveEndpoints(array $bankCatalog, string $mode, array $config): array
    {
        /** @var array<string, string> $endpoints */
        $endpoints = $bankCatalog[$mode] ?? [];

        $overrides = [
            'enrollment' => ['enrollment_url', 'gateway_3d_url'],
            'vpos' => ['vpos_url', 'payment_url', 'api_base_url'],
            'search' => ['search_url', 'query_url'],
        ];
        foreach ($overrides as $key => $configKeys) {
            foreach ($configKeys as $configKey) {
                $value = trim((string) ($config[$configKey] ?? ''));
                if ($value !== '') {
                    $endpoints[$key] = $value;
                    break;
                }
            }
        }

        foreach (['enrollment', 'vpos', 'search'] as $required) {
            $this->assertHttps((string) ($endpoints[$required] ?? ''));
        }

        return $endpoints;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || !str_starts_with($url, 'https://')) {
            throw new GatewayException('PayFlex endpoint must be an https URL.');
        }
    }
}
