<?php

declare(strict_types=1);

namespace OmniPayment;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsAgriculture;
use OmniPayment\Contracts\SupportsBinQuery;
use OmniPayment\Contracts\SupportsCampaignQuery;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsCardVerification;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsIyzicoServices;
use OmniPayment\Contracts\SupportsMetropolServices;
use OmniPayment\Contracts\SupportsOtp;
use OmniPayment\Contracts\SupportsPoints;
use OmniPayment\Contracts\SupportsRecurring;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsParamServices;
use OmniPayment\Contracts\SupportsPayTrServices;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsQueryDetailed;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsReversal;
use OmniPayment\Contracts\SupportsSettlementQuery;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenFlexServices;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Contracts\SupportsWebhookAcknowledgement;
use OmniPayment\Contracts\SupportsWebhookVerification;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\Akbank\AkbankGateway;
use OmniPayment\Gateways\Albaraka\AlbarakaGateway;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\AlternatifbankNestpay\AlternatifbankNestpayGateway;
use OmniPayment\Gateways\AnadolubankNestpay\AnadolubankNestpayGateway;
use OmniPayment\Gateways\Denizbank\DenizbankGateway;
use OmniPayment\Gateways\EnparaPayfor\EnparaPayforGateway;
use OmniPayment\Gateways\Garanti\GarantiGateway;
use OmniPayment\Gateways\HalkbankNestpay\HalkbankNestpayGateway;
use OmniPayment\Gateways\IngbankNestpay\IngbankNestpayGateway;
use OmniPayment\Gateways\Iyzico\IyzicoGateway;
use OmniPayment\Gateways\Kuveyt\KuveytGateway;
use OmniPayment\Gateways\Param\ParamGateway;
use OmniPayment\Gateways\Paratika\ParatikaGateway;
use OmniPayment\Gateways\Paycell\PaycellGateway;
use OmniPayment\Gateways\PayTr\PayTrGateway;
use OmniPayment\Gateways\Pluxee\PluxeeGateway;
use OmniPayment\Gateways\IsbankNestpay\IsbankNestpayGateway;
use OmniPayment\Gateways\IsbankPayflex\IsbankPayflexGateway;
use OmniPayment\Gateways\Metropol\MetropolGateway;
use OmniPayment\Gateways\Moka\MokaGateway;
use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Gateways\QnbNestpay\QnbNestpayGateway;
use OmniPayment\Gateways\QnbPayfor\QnbPayforGateway;
use OmniPayment\Gateways\SekerbankNestpay\SekerbankNestpayGateway;
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Gateways\Sipay\SipayGateway;
use OmniPayment\Gateways\TebNestpay\TebNestpayGateway;
use OmniPayment\Gateways\Ticket\TicketGateway;
use OmniPayment\Gateways\TokenFlex\TokenFlexGateway;
use OmniPayment\Gateways\Tosla\ToslaGateway;
use OmniPayment\Gateways\TurkiyefinansNestpay\TurkiyefinansNestpayGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway;
use OmniPayment\Gateways\Yapikredi\YapikrediGateway;
use OmniPayment\Gateways\ZiraatKatilimPayfor\ZiraatKatilimPayforGateway;
use OmniPayment\Gateways\ZiraatNestpay\ZiraatNestpayGateway;
use OmniPayment\Gateways\ZiraatPayflex\ZiraatPayflexGateway;
use OmniPayment\Models\Card;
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
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PointQueryRequest;
use OmniPayment\Models\Request\PointSaleRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\ResendOtpRequest;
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
use OmniPayment\Models\Request\VerifyOtpRequest;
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
use OmniPayment\Models\Response\OtpResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PointQueryResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryDetailedResponse;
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

final class PaymentClient
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function vakifbank(array $config, array $options = []): self
    {
        return new self(new VakifbankPayflexGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function ziraatPayflex(array $config, array $options = []): self
    {
        return new self(new ZiraatPayflexGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function isbankPayflex(array $config, array $options = []): self
    {
        return new self(new IsbankPayflexGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function setcard(array $config, array $options = []): self
    {
        return new self(new SetcardGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function multinet(array $config, array $options = []): self
    {
        return new self(new MultinetGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function tokenflex(array $config, array $options = []): self
    {
        return new self(new TokenFlexGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function metropol(array $config, array $options = []): self
    {
        return new self(new MetropolGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function pluxee(array $config, array $options = []): self
    {
        return new self(new PluxeeGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function ticket(array $config, array $options = []): self
    {
        return new self(new TicketGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function akbank(array $config, array $options = []): self
    {
        return new self(new AkbankGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function akbankNestpay(array $config, array $options = []): self
    {
        return new self(new AkbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function isbankNestpay(array $config, array $options = []): self
    {
        return new self(new IsbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function halkbankNestpay(array $config, array $options = []): self
    {
        return new self(new HalkbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function ziraatNestpay(array $config, array $options = []): self
    {
        return new self(new ZiraatNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function tebNestpay(array $config, array $options = []): self
    {
        return new self(new TebNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function qnbNestpay(array $config, array $options = []): self
    {
        return new self(new QnbNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function finansbankNestpay(array $config, array $options = []): self
    {
        return self::qnbNestpay($config, $options);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function ingbankNestpay(array $config, array $options = []): self
    {
        return new self(new IngbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function sekerbankNestpay(array $config, array $options = []): self
    {
        return new self(new SekerbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function anadolubankNestpay(array $config, array $options = []): self
    {
        return new self(new AnadolubankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function alternatifbankNestpay(array $config, array $options = []): self
    {
        return new self(new AlternatifbankNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function turkiyefinansNestpay(array $config, array $options = []): self
    {
        return new self(new TurkiyefinansNestpayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function qnbPayfor(array $config, array $options = []): self
    {
        return new self(new QnbPayforGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function finansbankPayfor(array $config, array $options = []): self
    {
        return self::qnbPayfor($config, $options);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function enparaPayfor(array $config, array $options = []): self
    {
        return new self(new EnparaPayforGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function ziraatKatilimPayfor(array $config, array $options = []): self
    {
        return new self(new ZiraatKatilimPayforGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function garanti(array $config, array $options = []): self
    {
        return new self(new GarantiGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function denizbank(array $config, array $options = []): self
    {
        return new self(new DenizbankGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function yapikredi(array $config, array $options = []): self
    {
        return new self(new YapikrediGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function albaraka(array $config, array $options = []): self
    {
        return new self(new AlbarakaGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function kuveyt(array $config, array $options = []): self
    {
        return new self(new KuveytGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function vakifKatilim(array $config, array $options = []): self
    {
        return new self(new VakifKatilimGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function iyzico(array $config, array $options = []): self
    {
        return new self(new IyzicoGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function paytr(array $config, array $options = []): self
    {
        return new self(new PayTrGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function param(array $config, array $options = []): self
    {
        return new self(new ParamGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function tosla(array $config, array $options = []): self
    {
        return new self(new ToslaGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function sipay(array $config, array $options = []): self
    {
        return new self(new SipayGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function moka(array $config, array $options = []): self
    {
        return new self(new MokaGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function paratika(array $config, array $options = []): self
    {
        return new self(new ParatikaGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function paycell(array $config, array $options = []): self
    {
        return new self(new PaycellGateway($config, $options));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $options
     */
    public static function make(string $gateway, array $config, array $options = []): self
    {
        /** @var array<string, class-string<PaymentGatewayInterface>> $gateways */
        $gateways = require __DIR__ . '/Config/gateways.php';

        if (!isset($gateways[$gateway])) {
            throw new GatewayException("Unknown gateway [{$gateway}].");
        }

        $class = $gateways[$gateway];

        return new self(new $class($config, $options));
    }

    public function gateway(): PaymentGatewayInterface
    {
        return $this->gateway;
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        return $this->gateway->pay($request);
    }

    public function refund(RefundRequest $request): RefundResponse
    {
        $this->assertCapability(SupportsRefund::class);

        /** @var PaymentGatewayInterface&SupportsRefund $gateway */
        $gateway = $this->gateway;

        return $gateway->refund($request);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $this->assertCapability(SupportsPartialRefund::class);

        /** @var PaymentGatewayInterface&SupportsPartialRefund $gateway */
        $gateway = $this->gateway;

        return $gateway->partialRefund($request);
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $this->assertCapability(SupportsCancel::class);

        /** @var PaymentGatewayInterface&SupportsCancel $gateway */
        $gateway = $this->gateway;

        return $gateway->cancel($request);
    }

    public function reversal(ReversalRequest $request): ReversalResponse
    {
        $this->assertCapability(SupportsReversal::class);

        /** @var PaymentGatewayInterface&SupportsReversal $gateway */
        $gateway = $this->gateway;

        return $gateway->reversal($request);
    }

    public function query(QueryRequest $request): QueryResponse
    {
        $this->assertCapability(SupportsQuery::class);

        /** @var PaymentGatewayInterface&SupportsQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->query($request);
    }

    public function queryDetailed(QueryDetailedRequest $request): QueryDetailedResponse
    {
        $this->assertCapability(SupportsQueryDetailed::class);

        /** @var PaymentGatewayInterface&SupportsQueryDetailed $gateway */
        $gateway = $this->gateway;

        return $gateway->queryDetailed($request);
    }

    public function settlement(SettlementRequest $request): SettlementResponse
    {
        $this->assertCapability(SupportsSettlementQuery::class);

        /** @var PaymentGatewayInterface&SupportsSettlementQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->settlement($request);
    }

    public function settlementDetail(SettlementDetailRequest $request): SettlementDetailResponse
    {
        $this->assertCapability(SupportsSettlementQuery::class);

        /** @var PaymentGatewayInterface&SupportsSettlementQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->settlementDetail($request);
    }

    public function openBatch(?OpenBatchRequest $request = null): OpenBatchResponse
    {
        $this->assertCapability(SupportsSettlementQuery::class);

        /** @var PaymentGatewayInterface&SupportsSettlementQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->openBatch($request);
    }

    public function capture(CaptureRequest $request): CaptureResponse
    {
        $this->assertCapability(SupportsCapture::class);

        /** @var PaymentGatewayInterface&SupportsCapture $gateway */
        $gateway = $this->gateway;

        return $gateway->capture($request);
    }

    public function verifyOtp(VerifyOtpRequest $request): OtpResponse
    {
        $this->assertCapability(SupportsOtp::class);

        /** @var PaymentGatewayInterface&SupportsOtp $gateway */
        $gateway = $this->gateway;

        return $gateway->verifyOtp($request);
    }

    public function resendOtp(ResendOtpRequest $request): OtpResponse
    {
        $this->assertCapability(SupportsOtp::class);

        /** @var PaymentGatewayInterface&SupportsOtp $gateway */
        $gateway = $this->gateway;

        return $gateway->resendOtp($request);
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $this->assertCapability(SupportsPreAuth::class);

        /** @var PaymentGatewayInterface&SupportsPreAuth $gateway */
        $gateway = $this->gateway;

        return $gateway->preAuth($request);
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $this->assertCapability(SupportsThreeD::class);

        /** @var PaymentGatewayInterface&SupportsThreeD $gateway */
        $gateway = $this->gateway;

        return $gateway->createThreeDForm($request);
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $this->assertCapability(SupportsThreeD::class);

        /** @var PaymentGatewayInterface&SupportsThreeD $gateway */
        $gateway = $this->gateway;

        return $gateway->verify($request);
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $this->assertCapability(SupportsPaymentForm::class);

        /** @var PaymentGatewayInterface&SupportsPaymentForm $gateway */
        $gateway = $this->gateway;

        return $gateway->createPaymentForm($request);
    }

    public function verifyPaymentForm(PaymentFormVerifyRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsPaymentForm::class);

        /** @var PaymentGatewayInterface&SupportsPaymentForm $gateway */
        $gateway = $this->gateway;

        return $gateway->verifyPaymentForm($request);
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $this->assertCapability(SupportsTokenization::class);

        /** @var PaymentGatewayInterface&SupportsTokenization $gateway */
        $gateway = $this->gateway;

        return $gateway->createCustomer($request);
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $this->assertCapability(SupportsTokenization::class);

        /** @var PaymentGatewayInterface&SupportsTokenization $gateway */
        $gateway = $this->gateway;

        return $gateway->updateCustomer($request);
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $this->assertCapability(SupportsTokenization::class);

        /** @var PaymentGatewayInterface&SupportsTokenization $gateway */
        $gateway = $this->gateway;

        return $gateway->tokenize($request);
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        $this->assertCapability(SupportsTokenization::class);

        /** @var PaymentGatewayInterface&SupportsTokenization $gateway */
        $gateway = $this->gateway;

        return $gateway->updateCard($request);
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $this->assertCapability(SupportsCardDeletion::class);

        /** @var PaymentGatewayInterface&SupportsCardDeletion $gateway */
        $gateway = $this->gateway;

        return $gateway->deleteCard($request);
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $this->assertCapability(SupportsCardList::class);

        /** @var PaymentGatewayInterface&SupportsCardList $gateway */
        $gateway = $this->gateway;

        return $gateway->listCards($request);
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $this->assertCapability(SupportsInstallmentQuery::class);

        /** @var PaymentGatewayInterface&SupportsInstallmentQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->queryInstallments($request);
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsInstallmentQuery::class);

        /** @var PaymentGatewayInterface&SupportsInstallmentQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->vftPay($request);
    }

    public function queryPoints(PointQueryRequest $request): PointQueryResponse
    {
        $this->assertCapability(SupportsPoints::class);

        /** @var PaymentGatewayInterface&SupportsPoints $gateway */
        $gateway = $this->gateway;

        return $gateway->queryPoints($request);
    }

    public function payWithPoints(PointSaleRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsPoints::class);

        /** @var PaymentGatewayInterface&SupportsPoints $gateway */
        $gateway = $this->gateway;

        return $gateway->payWithPoints($request);
    }

    public function agricultureSale(AgricultureSaleRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsAgriculture::class);

        /** @var PaymentGatewayInterface&SupportsAgriculture $gateway */
        $gateway = $this->gateway;

        return $gateway->agricultureSale($request);
    }

    public function agricultureFlexSale(AgricultureFlexSaleRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsAgriculture::class);

        /** @var PaymentGatewayInterface&SupportsAgriculture $gateway */
        $gateway = $this->gateway;

        return $gateway->agricultureFlexSale($request);
    }

    public function agricultureLimit(AgricultureCardRequest $request): AgricultureLimitResponse
    {
        $this->assertCapability(SupportsAgriculture::class);

        /** @var PaymentGatewayInterface&SupportsAgriculture $gateway */
        $gateway = $this->gateway;

        return $gateway->agricultureLimit($request);
    }

    public function agriculturePlan(AgricultureCardRequest $request): AgriculturePlanResponse
    {
        $this->assertCapability(SupportsAgriculture::class);

        /** @var PaymentGatewayInterface&SupportsAgriculture $gateway */
        $gateway = $this->gateway;

        return $gateway->agriculturePlan($request);
    }

    public function agricultureFlexRefund(AgricultureFlexRefundRequest $request): RefundResponse
    {
        $this->assertCapability(SupportsAgriculture::class);

        /** @var PaymentGatewayInterface&SupportsAgriculture $gateway */
        $gateway = $this->gateway;

        return $gateway->agricultureFlexRefund($request);
    }

    public function createRecurring(RecurringRequest $request): PaymentResponse
    {
        $this->assertCapability(SupportsRecurring::class);

        /** @var PaymentGatewayInterface&SupportsRecurring $gateway */
        $gateway = $this->gateway;

        return $gateway->createRecurring($request);
    }

    public function queryRecurring(RecurringQueryRequest $request): RecurringQueryResponse
    {
        $this->assertCapability(SupportsRecurring::class);

        /** @var PaymentGatewayInterface&SupportsRecurring $gateway */
        $gateway = $this->gateway;

        return $gateway->queryRecurring($request);
    }

    public function updateRecurring(RecurringUpdateRequest $request): RecurringUpdateResponse
    {
        $this->assertCapability(SupportsRecurring::class);

        /** @var PaymentGatewayInterface&SupportsRecurring $gateway */
        $gateway = $this->gateway;

        return $gateway->updateRecurring($request);
    }

    public function verifyCard(CardVerificationRequest $request): CardVerificationResponse
    {
        $this->assertCapability(SupportsCardVerification::class);

        /** @var PaymentGatewayInterface&SupportsCardVerification $gateway */
        $gateway = $this->gateway;

        return $gateway->verifyCard($request);
    }

    public function queryCampaigns(?CampaignQueryRequest $request = null): CampaignQueryResponse
    {
        $this->assertCapability(SupportsCampaignQuery::class);

        /** @var PaymentGatewayInterface&SupportsCampaignQuery $gateway */
        $gateway = $this->gateway;

        return $gateway->queryCampaigns($request);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    public function verifyWebhook(array $payload, array $headers = []): array
    {
        $this->assertCapability(SupportsWebhookVerification::class);

        /** @var PaymentGatewayInterface&SupportsWebhookVerification $gateway */
        $gateway = $this->gateway;

        return $gateway->verifyWebhook($payload, $headers);
    }

    public function webhookAcknowledgement(bool $handled = true): string
    {
        $this->assertCapability(SupportsWebhookAcknowledgement::class);

        /** @var PaymentGatewayInterface&SupportsWebhookAcknowledgement $gateway */
        $gateway = $this->gateway;

        return $gateway->webhookAcknowledgement($handled);
    }

    public function webhookAcknowledgementContentType(): string
    {
        $this->assertCapability(SupportsWebhookAcknowledgement::class);

        /** @var PaymentGatewayInterface&SupportsWebhookAcknowledgement $gateway */
        $gateway = $this->gateway;

        return $gateway->webhookAcknowledgementContentType();
    }

    /**
     * @return array<string, mixed>
     */
    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        if ($this->gateway instanceof SupportsPayTrServices) {
            return $this->paytrServices()->queryBin($binNumber, $conversationId);
        }
        if ($this->gateway instanceof SupportsParamServices) {
            return $this->paramServices()->queryBin($binNumber, $conversationId);
        }
        if ($this->gateway instanceof SupportsBinQuery) {
            /** @var PaymentGatewayInterface&SupportsBinQuery $gateway */
            $gateway = $this->gateway;

            return $gateway->queryBin($binNumber, $conversationId);
        }

        return $this->iyzicoServices()->queryBin($binNumber, $conversationId);
    }

    public function createPayWithIyzicoForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->iyzicoServices()->createPayWithIyzicoForm($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function initializeBkm(PaymentFormRequest $request): array
    {
        return $this->iyzicoServices()->initializeBkm($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveBkm(string $token, ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->retrieveBkm($token, $conversationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function addBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->addBlacklistedCard($cardUserKey, $cardToken, $conversationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveBlacklistedCard(string $cardNumber, ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->retrieveBlacklistedCard($cardNumber, $conversationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeBlacklistedCard(string $cardUserKey, string $cardToken, ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->removeBlacklistedCard($cardUserKey, $cardToken, $conversationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function inquireLoyalty(Card $card, string $currency = 'TRY', ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->inquireLoyalty($card, $currency, $conversationId);
    }

    public function createThreeDPreAuthForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        return $this->iyzicoServices()->createThreeDPreAuthForm($request);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createSubMerchant(array $payload): array
    {
        return $this->iyzicoServices()->createSubMerchant($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateSubMerchant(array $payload): array
    {
        return $this->iyzicoServices()->updateSubMerchant($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveSubMerchant(string $subMerchantExternalId): array
    {
        return $this->iyzicoServices()->retrieveSubMerchant($subMerchantExternalId);
    }

    /**
     * @return array<string, mixed>
     */
    public function approveItem(string $paymentTransactionId): array
    {
        return $this->iyzicoServices()->approveItem($paymentTransactionId);
    }

    /**
     * @return array<string, mixed>
     */
    public function disapproveItem(string $paymentTransactionId): array
    {
        return $this->iyzicoServices()->disapproveItem($paymentTransactionId);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updatePaymentItem(array $payload): array
    {
        return $this->iyzicoServices()->updatePaymentItem($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createLink(array $payload): array
    {
        if ($this->gateway instanceof SupportsPayTrServices) {
            return $this->paytrServices()->createLink($payload);
        }

        return $this->iyzicoServices()->createLink($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createFastLink(array $payload): array
    {
        return $this->iyzicoServices()->createFastLink($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateLink(string $token, array $payload): array
    {
        return $this->iyzicoServices()->updateLink($token, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateLinkStatus(string $token, string $status): array
    {
        return $this->iyzicoServices()->updateLinkStatus($token, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public function searchLinks(int $page = 1, int $count = 10): array
    {
        return $this->iyzicoServices()->searchLinks($page, $count);
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveLink(string $token): array
    {
        return $this->iyzicoServices()->retrieveLink($token);
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteLink(string $token): array
    {
        if ($this->gateway instanceof SupportsPayTrServices) {
            return $this->paytrServices()->deleteLink($token);
        }

        return $this->iyzicoServices()->deleteLink($token);
    }

    public function createEftPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->paytrServices()->createEftPaymentForm($request);
    }

    public function createBkmForm(PaymentFormRequest $request): ThreeDFormResponse
    {
        return $this->paytrServices()->createBkmForm($request);
    }

    public function createStoredCardThreeDForm(
        PaymentFormRequest $request,
        string $utoken,
        string $ctoken,
        ?string $cvv = null,
        int $installment = 1,
    ): ThreeDFormResponse {
        return $this->paytrServices()->createStoredCardThreeDForm($request, $utoken, $ctoken, $cvv, $installment);
    }

    /**
     * @return array<string, mixed>
     */
    public function installmentRates(?string $requestId = null): array
    {
        if ($this->gateway instanceof SupportsParamServices) {
            return $this->paramServices()->installmentRates($requestId);
        }

        return $this->paytrServices()->installmentRates($requestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendLinkSms(string $id, string $cellPhone): array
    {
        return $this->paytrServices()->sendLinkSms($id, $cellPhone);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendLinkEmail(string $id, string $email): array
    {
        return $this->paytrServices()->sendLinkEmail($id, $email);
    }

    public function verifyLinkCallback(PaymentFormVerifyRequest $request): PaymentResponse
    {
        return $this->paytrServices()->verifyLinkCallback($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionHistory(string $startDate, string $endDate, ?string $type = null, ?string $status = null): array
    {
        if ($this->gateway instanceof SupportsParamServices) {
            return $this->paramServices()->transactionHistory($startDate, $endDate, $type, $status);
        }

        return $this->paytrServices()->transactionHistory($startDate, $endDate);
    }

    /**
     * @return array<string, mixed>
     */
    public function companyRates(): array
    {
        return $this->paramServices()->companyRates();
    }

    /**
     * @param array<string, mixed> $rates
     * @return array<string, mixed>
     */
    public function updateSpecialRates(string $rateId, array $rates): array
    {
        return $this->paramServices()->updateSpecialRates($rateId, $rates);
    }

    public function payLegacy(PaymentRequest $request): PaymentResponse
    {
        return $this->paramServices()->payLegacy($request);
    }

    public function payPosOdeme(PaymentRequest $request): PaymentResponse
    {
        return $this->paramServices()->payPosOdeme($request);
    }

    public function payWns(PaymentRequest $request): PaymentResponse
    {
        return $this->paramServices()->payWns($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function queryByReceipt(string $dekontId, ?string $orderId = null, ?string $islemId = null): array
    {
        return $this->paramServices()->queryByReceipt($dekontId, $orderId, $islemId);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelByReceipt(string $dekontId, string $status = 'IPTAL'): array
    {
        return $this->paramServices()->cancelByReceipt($dekontId, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public function refundByReceipt(string $dekontId, int $amount, string $status = 'IADE'): array
    {
        return $this->paramServices()->refundByReceipt($dekontId, $amount, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendReceipt(string $dekontId, string $email): array
    {
        return $this->paramServices()->sendReceipt($dekontId, $email);
    }

    /**
     * @return array<string, mixed>
     */
    public function etsKontrol(string $kisiTc): array
    {
        return $this->paramServices()->etsKontrol($kisiTc);
    }

    public function createSharedPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        return $this->paramServices()->createSharedPaymentForm($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function sharedPaymentList(string $startDate, string $endDate, ?string $terminalId = null, ?string $kisiTc = null): array
    {
        return $this->paramServices()->sharedPaymentList($startDate, $endDate, $terminalId, $kisiTc);
    }

    /**
     * @return array<string, mixed>
     */
    public function sendHostReceipt(string $dekontId, string $email, ?string $clientIp = null): array
    {
        return $this->paramServices()->sendHostReceipt($dekontId, $email, $clientIp);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionPreview(array $payload): array
    {
        return $this->paramServices()->instructionPreview($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionSave(array $payload): array
    {
        return $this->paramServices()->instructionSave($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionList(array $payload): array
    {
        return $this->paramServices()->instructionList($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionDetail(array $payload): array
    {
        return $this->paramServices()->instructionDetail($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionActivate(array $payload): array
    {
        return $this->paramServices()->instructionActivate($payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function instructionDeactivate(array $payload): array
    {
        return $this->paramServices()->instructionDeactivate($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function encryptInstructionCard(string $cardNumber, string $merchantUid): array
    {
        return $this->paramServices()->encryptInstructionCard($cardNumber, $merchantUid);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function platformTransfer(array $payload): array
    {
        return $this->paytrServices()->platformTransfer($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function returnedTransfers(string $startDate, string $endDate, bool $dummy = false): array
    {
        return $this->paytrServices()->returnedTransfers($startDate, $endDate, $dummy);
    }

    /**
     * @param list<array<string, mixed>>|string $transInfo
     * @return array<string, mixed>
     */
    public function sendReturnedFromAccount(string $transId, array|string $transInfo): array
    {
        return $this->paytrServices()->sendReturnedFromAccount($transId, $transInfo);
    }

    /**
     * @return array<string, mixed>
     */
    public function reportingScroll(?string $transactionDate = null, ?string $conversationId = null): array
    {
        return $this->iyzicoServices()->reportingScroll($transactionDate, $conversationId);
    }

    /**
     * @return array<string, mixed>
     */
    public function reportingTransactions(string $transactionDate, int $page = 1): array
    {
        return $this->iyzicoServices()->reportingTransactions($transactionDate, $page);
    }

    /**
     * @return array<string, mixed>
     */
    public function reportingPayment(string $paymentId): array
    {
        return $this->iyzicoServices()->reportingPayment($paymentId);
    }

    /**
     * @return array<string, mixed>
     */
    public function payoutCompleted(string $date): array
    {
        return $this->iyzicoServices()->payoutCompleted($date);
    }

    /**
     * @return array<string, mixed>
     */
    public function bouncedPayments(string $date): array
    {
        return $this->iyzicoServices()->bouncedPayments($date);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function subscriptionRequest(string $method, string $path, ?array $payload = null): array
    {
        return $this->iyzicoServices()->subscriptionRequest($method, $path, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function payPos(string $operation, array $payload): array
    {
        return $this->iyzicoServices()->payPos($operation, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function usableWallets(string $cardNo): array
    {
        return $this->metropolServices()->usableWallets($cardNo);
    }

    /**
     * @return array<string, mixed>
     */
    public function healthCheck(): array
    {
        if ($this->gateway instanceof SupportsIyzicoServices) {
            return $this->iyzicoServices()->healthCheck();
        }

        return $this->tokenFlexServices()->healthCheck();
    }

    /**
     * @return array<string, mixed>
     */
    public function eod(int $batchNo): array
    {
        return $this->tokenFlexServices()->eod($batchNo);
    }

    /**
     * @return array<string, mixed>
     */
    public function batchSummary(int $batchNo): array
    {
        return $this->tokenFlexServices()->batchSummary($batchNo);
    }

    /**
     * @return array<string, mixed>
     */
    public function batchTransactions(int $batchNo): array
    {
        return $this->tokenFlexServices()->batchTransactions($batchNo);
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionsByDate(string $date, ?int $filterMerchantNo = null, ?int $filterTerminalNo = null): array
    {
        return $this->tokenFlexServices()->transactionsByDate($date, $filterMerchantNo, $filterTerminalNo);
    }

    /**
     * @return array<string, mixed>
     */
    public function allTransactionsByDateRange(string $startDate, string $endDate): array
    {
        return $this->tokenFlexServices()->allTransactionsByDateRange($startDate, $endDate);
    }

    /**
     * @return array<string, mixed>
     */
    public function nonApplicationTransactions(
        string $startDate,
        string $endDate,
        int $filterMerchantNo,
        ?int $filterTerminalNo = null,
    ): array {
        return $this->tokenFlexServices()->nonApplicationTransactions(
            $startDate,
            $endDate,
            $filterMerchantNo,
            $filterTerminalNo,
        );
    }

    private function metropolServices(): SupportsMetropolServices
    {
        $this->assertCapability(SupportsMetropolServices::class);

        /** @var PaymentGatewayInterface&SupportsMetropolServices $gateway */
        $gateway = $this->gateway;

        return $gateway;
    }

    private function tokenFlexServices(): SupportsTokenFlexServices
    {
        $this->assertCapability(SupportsTokenFlexServices::class);

        /** @var PaymentGatewayInterface&SupportsTokenFlexServices $gateway */
        $gateway = $this->gateway;

        return $gateway;
    }

    private function iyzicoServices(): SupportsIyzicoServices
    {
        $this->assertCapability(SupportsIyzicoServices::class);

        /** @var PaymentGatewayInterface&SupportsIyzicoServices $gateway */
        $gateway = $this->gateway;

        return $gateway;
    }

    private function paytrServices(): SupportsPayTrServices
    {
        $this->assertCapability(SupportsPayTrServices::class);

        /** @var PaymentGatewayInterface&SupportsPayTrServices $gateway */
        $gateway = $this->gateway;

        return $gateway;
    }

    private function paramServices(): SupportsParamServices
    {
        $this->assertCapability(SupportsParamServices::class);

        /** @var PaymentGatewayInterface&SupportsParamServices $gateway */
        $gateway = $this->gateway;

        return $gateway;
    }

    /**
     * @param class-string $capability
     */
    private function assertCapability(string $capability): void
    {
        if (!$this->gateway instanceof $capability) {
            throw new GatewayException(sprintf(
                'Gateway [%s] does not support [%s].',
                $this->gateway->name(),
                $capability,
            ));
        }
    }
}
