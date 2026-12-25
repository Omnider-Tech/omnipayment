<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsRecurring;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Contracts\SupportsSubMerchant;
use OmniPayment\Contracts\SupportsThreeD;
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
use OmniPayment\Gateways\PayFlex\Requests\AgricultureRequest as PayFlexAgricultureRequest;
use OmniPayment\Gateways\PayFlex\Requests\CallbackRequest as PayFlexCallbackRequest;
use OmniPayment\Gateways\PayFlex\Requests\CampaignRequest as PayFlexCampaignRequest;
use OmniPayment\Gateways\PayFlex\Requests\CardStorageRequest as PayFlexCardStorageRequest;
use OmniPayment\Gateways\PayFlex\Requests\CardVerificationRequest as PayFlexCardVerificationRequest;
use OmniPayment\Gateways\PayFlex\Requests\EnrollmentRequest as PayFlexEnrollmentRequest;
use OmniPayment\Gateways\PayFlex\Requests\PointRequest as PayFlexPointRequest;
use OmniPayment\Gateways\PayFlex\Requests\RecurringRequest as PayFlexRecurringRequest;
use OmniPayment\Gateways\PayFlex\Requests\InstallmentRequest as PayFlexInstallmentRequest;
use OmniPayment\Gateways\PayFlex\Requests\PaymentRequest as PayFlexPaymentRequest;
use OmniPayment\Gateways\PayFlex\Requests\QueryRequest as PayFlexQueryRequest;
use OmniPayment\Gateways\PayFlex\Requests\RefundRequest as PayFlexRefundRequest;
use OmniPayment\Gateways\PayFlex\Requests\SettlementRequest as PayFlexSettlementRequest;
use OmniPayment\Gateways\PayFlex\Responses\AgricultureResponse as PayFlexAgricultureResponse;
use OmniPayment\Gateways\PayFlex\Responses\CallbackResponse as PayFlexCallbackResponse;
use OmniPayment\Gateways\PayFlex\Responses\CampaignResponse as PayFlexCampaignResponse;
use OmniPayment\Gateways\PayFlex\Responses\CardStorageResponse as PayFlexCardStorageResponse;
use OmniPayment\Gateways\PayFlex\Responses\CardVerificationResponse as PayFlexCardVerificationResponse;
use OmniPayment\Gateways\PayFlex\Responses\EnrollmentResponse as PayFlexEnrollmentResponse;
use OmniPayment\Gateways\PayFlex\Responses\PointResponse as PayFlexPointResponse;
use OmniPayment\Gateways\PayFlex\Responses\RecurringResponse as PayFlexRecurringResponse;
use OmniPayment\Gateways\PayFlex\Responses\InstallmentResponse as PayFlexInstallmentResponse;
use OmniPayment\Gateways\PayFlex\Responses\PaymentResponse as PayFlexPaymentResponse;
use OmniPayment\Gateways\PayFlex\Responses\QueryResponse as PayFlexQueryResponse;
use OmniPayment\Gateways\PayFlex\Responses\RefundResponse as PayFlexRefundResponse;
use OmniPayment\Gateways\PayFlex\Responses\SettlementResponse as PayFlexSettlementResponse;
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
    SupportsReversal,
    SupportsRecurring,
    SupportsSubMerchant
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
        $raw = $this->sendVpos(PayFlexPaymentRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex payment failed.', $raw);
        }

        return $response;
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $this->assertVakifbankFeature('queryInstallments');
        $raw = $this->sendVpos(PayFlexInstallmentRequest::vftSearch(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexInstallmentResponse::fromVftSearch(
            $raw,
            $request->installment,
            $request->amount,
            $request->currency,
        );
        if (!$response->success) {
            throw new QueryException($response->resultDetail ?: 'PayFlex VFTSearch failed.', $raw);
        }

        return $response;
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        $this->assertVakifbankFeature('vftPay');
        $raw = $this->sendVpos(PayFlexInstallmentRequest::vftSale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex VFTSale failed.', $raw);
        }

        return $response;
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $raw = $this->sendVpos(PayFlexPaymentRequest::auth(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));

        $response = PayFlexPaymentResponse::preAuth($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex pre-auth failed.', $raw);
        }

        return $response;
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $raw = $this->sendVpos(PayFlexRefundRequest::capture(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexPaymentResponse::capture($raw);
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'PayFlex capture failed.', $raw);
        }

        return $response;
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $raw = $this->sendVpos(PayFlexRefundRequest::refund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexRefundResponse::fromVpos($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayFlex refund failed.', $raw);
        }

        return $response;
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $raw = $this->sendVpos(PayFlexRefundRequest::partialRefund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexRefundResponse::partial($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayFlex partial refund failed.', $raw);
        }

        return $response;
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $raw = $this->sendVpos(PayFlexRefundRequest::cancel(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexPaymentResponse::cancel($raw);
        if (!$response->success) {
            throw new CancelException($response->resultDetail ?: 'PayFlex cancel failed.', $raw);
        }

        return $response;
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $raw = $this->sendVpos(PayFlexRefundRequest::reversal(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));

        $response = PayFlexPaymentResponse::reversal($raw);
        if (!$response->success) {
            throw new ReversalException($response->resultDetail ?: 'PayFlex reversal failed.', $raw);
        }

        return $response;
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $xml = PayFlexQueryRequest::toXml($request, $this->merchantId(), $this->password());
        $rawXml = $this->http->postPrmstr($this->endpoint('search'), $xml);
        $raw = $this->parseXml($rawXml);
        $response = PayFlexQueryResponse::fromSearch($raw);

        if (!$response->success) {
            throw new QueryException($response->resultDetail ?: 'PayFlex query failed.', $raw);
        }

        return $response;
    }

    public function settlement(SettlementRequest $request): SettlementResponse
    {
        $this->assertVakifbankFeature('settlement');
        $raw = $this->sendUi(
            'settlement',
            PayFlexSettlementRequest::settlement($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexSettlementResponse::summary($raw);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'PayFlex settlement failed.', $raw);
        }

        return $response;
    }

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse
    {
        $this->assertVakifbankFeature('settlementDetail');
        $raw = $this->sendUi(
            'settlement_detail',
            PayFlexSettlementRequest::detail($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexSettlementResponse::detail($raw, $request->pageIndex, $request->pageSize);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'PayFlex settlement detail failed.', $raw);
        }

        return $response;
    }

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse
    {
        $this->assertVakifbankFeature('openBatch');
        $request ??= new OpenBatchRequest();
        $raw = $this->sendUi(
            'open_batch',
            PayFlexSettlementRequest::openBatch($request, $this->merchantId(), $this->password(), $this->terminalNo()),
        );
        $response = PayFlexSettlementResponse::openBatch($raw);
        if (!$response->success) {
            throw new SettlementException($response->resultDetail ?: 'PayFlex open batch query failed.', $raw);
        }

        return $response;
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $verifyId = $request->verifyEnrollmentRequestId ?: bin2hex(random_bytes(16));
        $fields = PayFlexEnrollmentRequest::toForm(
            $request,
            $this->merchantId(),
            $this->password(),
            $verifyId,
            $this->merchantType(),
            $this->subMerchantId(),
        );

        $rawXml = $this->http->postForm($this->endpoint('enrollment'), $fields);
        $raw = $this->parseXml($rawXml);

        return PayFlexEnrollmentResponse::fromMpi($raw, $verifyId, $this->threeDFormBuilder);
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $callback = PayFlexCallbackRequest::fromVerifyRequest($request);

        return PayFlexCallbackResponse::verify(
            $request,
            $callback,
            $this->hash,
            $this->merchantId(),
        );
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $this->assertVakifbankFeature('createCustomer');
        $raw = $this->sendUi(
            'create_customer',
            PayFlexCardStorageRequest::createCustomer($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexCardStorageResponse::customer($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex customer create failed.', $raw);
        }

        return $response;
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $this->assertVakifbankFeature('updateCustomer');
        $raw = $this->sendUi(
            'edit_customer',
            PayFlexCardStorageRequest::editCustomer($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexCardStorageResponse::updatedCustomer($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex customer update failed.', $raw);
        }

        return $response;
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $this->assertVakifbankFeature('tokenize');
        $raw = $this->sendUi(
            'create_customer_pan',
            PayFlexCardStorageRequest::createCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexCardStorageResponse::tokenize($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex card storage failed.', $raw);
        }

        return $response;
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        $this->assertVakifbankFeature('updateCard');
        $raw = $this->sendUi(
            'edit_customer_pan',
            PayFlexCardStorageRequest::editCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexCardStorageResponse::tokenize($raw, $request->customerNumber);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex card update failed.', $raw);
        }

        return $response;
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $this->assertVakifbankFeature('deleteCard');
        $raw = $this->sendUi(
            'delete_customer_pan',
            PayFlexCardStorageRequest::deleteCustomerPan($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexCardStorageResponse::delete($raw, $request->customerNumber, $request->panCode);
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex card delete failed.', $raw);
        }

        return $response;
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $this->assertVakifbankFeature('listCards');
        $xml = PayFlexCardStorageRequest::searchCustomerPan(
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
        $response = PayFlexCardStorageResponse::list(
            $this->parseXml($rawXml),
            $request->customerNumber,
            $request->pageIndex,
            $request->pageSize,
        );
        if (!$response->success) {
            throw new TokenizationException($response->resultDetail ?: 'PayFlex card list failed.', $response->raw);
        }

        return $response;
    }

    public function verifyCard(CardVerificationRequest $request): CardVerificationResponse
    {
        $this->assertVakifbankFeature('verifyCard');
        $raw = $this->sendVpos(PayFlexCardVerificationRequest::toFields(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexCardVerificationResponse::fromVpos($raw);
        if (!$response->success) {
            throw new CardVerificationException($response->resultDetail ?: 'PayFlex CardTest failed.', $response->raw);
        }

        return $response;
    }

    public function queryCampaigns(?CampaignQueryRequest $request = null): CampaignQueryResponse
    {
        $this->assertVakifbankFeature('queryCampaigns');
        $raw = $this->sendVpos(PayFlexCampaignRequest::search(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexCampaignResponse::fromSearch($raw);
        if (!$response->success) {
            throw new CampaignException($response->resultDetail ?: 'PayFlex CampaignSearch failed.', $raw);
        }

        return $response;
    }

    public function queryPoints(PointQueryRequest $request): PointQueryResponse
    {
        $this->assertVakifbankFeature('queryPoints');
        $raw = $this->sendVpos(PayFlexPointRequest::search(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexPointResponse::fromSearch($raw);
        if (!$response->success) {
            throw new PointException($response->resultDetail ?: 'PayFlex PointSearch failed.', $raw);
        }

        return $response;
    }

    public function payWithPoints(PointSaleRequest $request): PaymentResponse
    {
        $this->assertVakifbankFeature('payWithPoints');
        $raw = $this->sendVpos(PayFlexPointRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex PointSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureSale(AgricultureSaleRequest $request): PaymentResponse
    {
        $this->assertVakifbankFeature('agricultureSale');
        $raw = $this->sendVpos(PayFlexAgricultureRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex TKSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureFlexSale(AgricultureFlexSaleRequest $request): PaymentResponse
    {
        $this->assertVakifbankFeature('agricultureFlexSale');
        $raw = $this->sendVpos(PayFlexAgricultureRequest::flexSale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex TKFlexSale failed.', $raw);
        }

        return $response;
    }

    public function agricultureLimit(AgricultureCardRequest $request): AgricultureLimitResponse
    {
        $this->assertVakifbankFeature('agricultureLimit');
        $raw = $this->sendVpos(PayFlexAgricultureRequest::cardQuery(
            'TKLimitSearch',
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexAgricultureResponse::limits($raw);
        if (!$response->success) {
            throw new AgricultureException($response->resultDetail ?: 'PayFlex TKLimitSearch failed.', $raw);
        }

        return $response;
    }

    public function agriculturePlan(AgricultureCardRequest $request): AgriculturePlanResponse
    {
        $this->assertVakifbankFeature('agriculturePlan');
        $raw = $this->sendVpos(PayFlexAgricultureRequest::cardQuery(
            'TKPlanSearch',
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexAgricultureResponse::plans($raw);
        if (!$response->success) {
            throw new AgricultureException($response->resultDetail ?: 'PayFlex TKPlanSearch failed.', $raw);
        }

        return $response;
    }

    public function agricultureFlexRefund(AgricultureFlexRefundRequest $request): RefundResponse
    {
        $this->assertVakifbankFeature('agricultureFlexRefund');
        $raw = $this->sendVpos(PayFlexAgricultureRequest::flexRefund(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
        ));
        $response = PayFlexRefundResponse::fromVpos($raw);
        if (!$response->success) {
            throw new RefundException($response->resultDetail ?: 'PayFlex agriculture flex refund failed.', $raw);
        }

        return $response;
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        $raw = $this->sendVpos(PayFlexRecurringRequest::sale(
            $request,
            $this->merchantId(),
            $this->password(),
            $this->terminalNo(),
            !empty($this->config['allow_non_secure']),
        ));
        $response = PayFlexPaymentResponse::fromVpos($raw);
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'PayFlex recurring sale failed.', $raw);
        }

        return $response;
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $this->assertVakifbankFeature('queryRecurring');
        $raw = $this->sendUi(
            'search_batch',
            PayFlexRecurringRequest::query($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexRecurringResponse::query($raw);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'PayFlex recurring query failed.', $raw);
        }

        return $response;
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $this->assertVakifbankFeature('updateRecurring');
        $raw = $this->sendUi(
            'edit_batch',
            PayFlexRecurringRequest::update($request, $this->merchantId(), $this->password()),
        );
        $response = PayFlexRecurringResponse::update($raw);
        if (!$response->success) {
            throw new RecurringException($response->resultDetail ?: 'PayFlex recurring update failed.', $raw);
        }

        return $response;
    }

    private function assertVakifbankFeature(string $feature): void
    {
        if ($this->bank !== 'vakifbank') {
            throw new GatewayException(sprintf(
                'PayFlex [%s] does not support [%s].',
                $this->gatewayName,
                $feature,
            ));
        }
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
            throw new PaymentException('PayFlex MerchantType 2 requires sub_merchant_id.');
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
