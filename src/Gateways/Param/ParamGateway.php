<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Param;

use OmniPayment\Contracts\PaymentGatewayInterface;
use OmniPayment\Contracts\SupportsCancel;
use OmniPayment\Contracts\SupportsCapture;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsParamServices;
use OmniPayment\Contracts\SupportsPartialRefund;
use OmniPayment\Contracts\SupportsPaymentForm;
use OmniPayment\Contracts\SupportsPreAuth;
use OmniPayment\Contracts\SupportsQuery;
use OmniPayment\Contracts\SupportsRefund;
use OmniPayment\Contracts\SupportsThreeD;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Param\Support\ParamXml;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PartialRefundRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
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
use OmniPayment\Models\Response\InstallmentQueryResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\PartialRefundResponse;
use OmniPayment\Models\Response\PaymentFormResponse;
use OmniPayment\Models\Response\PaymentResponse;
use OmniPayment\Models\Response\PreAuthResponse;
use OmniPayment\Models\Response\QueryResponse;
use OmniPayment\Models\Response\RefundResponse;
use OmniPayment\Models\Response\ThreeDFormResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\Models\Response\VerifyResponse;
use OmniPayment\Models\StoredCard;
use OmniPayment\Support\Hash\ParamHash;
use OmniPayment\Support\Http\HttpClient;
use OmniPayment\Support\ThreeDFormBuilder;

final class ParamGateway implements
    PaymentGatewayInterface,
    SupportsThreeD,
    SupportsPaymentForm,
    SupportsQuery,
    SupportsRefund,
    SupportsPartialRefund,
    SupportsCancel,
    SupportsPreAuth,
    SupportsCapture,
    SupportsCardList,
    SupportsCardDeletion,
    SupportsTokenization,
    SupportsInstallmentQuery,
    SupportsParamServices
{
    private const NS_POS = 'https://turkpos.com.tr/';

    private const NS_HOST = 'https://turkodeme.com.tr/';

    private const NS_KS = 'https://turkpara.com.tr/';

    private const NS_TALIMAT = 'http://tempuri.org/';

    private HttpClient $http;

    private ParamHash $hash;

    private ThreeDFormBuilder $formBuilder;

    /** @var array<string, string> */
    private array $endpoints;

    private string $clientCode;

    private string $username;

    private string $password;

    private string $guid;

    private string $terminalId;

    private string $clientIp;

    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(
        private readonly array $config,
        array $options = [],
    ) {
        $this->clientCode = $this->required('merchant_id', 'client_code', 'merchantId');
        $this->username = $this->required('username', 'user_name');
        $this->password = $this->required('password');
        $this->guid = $this->required('guid', 'secret_key', 'GUID');
        $this->terminalId = trim((string) ($this->config['terminal_id'] ?? $this->config['terminalId'] ?? ''));
        $this->clientIp = trim((string) ($this->config['client_ip'] ?? '127.0.0.1')) ?: '127.0.0.1';

        $catalog = require __DIR__ . '/Config/endpoints.php';
        $mode = !empty($this->config['test_mode']) ? 'test' : 'live';
        $this->http = new HttpClient($options + [
            'timeout' => (float) ($this->config['timeout'] ?? 30),
        ]);
        $this->endpoints = $this->resolveEndpoints($catalog[$mode] ?? []);
        $this->hash = new ParamHash();
        $this->formBuilder = new ThreeDFormBuilder();
    }

    public function name(): string
    {
        return 'param';
    }

    public function pay(PaymentRequest $request): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param pay().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Param amount must be greater than 0.');
        }

        if ($request->mpiTransactionId !== null && $request->mpiTransactionId !== '') {
            if ($request->cavv !== null && $request->cavv !== '') {
                return $this->completeThreeD($orderId, $request->mpiTransactionId, $request->cavv, $request->installment);
            }
            $query = $this->query(new QueryRequest(orderId: $orderId, amount: $request->amount));
            if (!$query->success) {
                throw new PaymentException($query->resultDetail ?: 'Param payment was not confirmed.', $query->raw);
            }

            return new PaymentResponse(
                success: true,
                status: TransactionStatus::Paid,
                transactionId: ParamXml::stringOrNull($query->transactions[0]['transactionid'] ?? null) ?? $orderId,
                orderId: $orderId,
                authCode: ParamXml::stringOrNull($query->transactions[0]['authCode'] ?? null),
                rrn: null,
                resultCode: $query->resultCode,
                resultDetail: $query->resultDetail,
                raw: $query->raw,
                installment: max(1, $request->installment),
            );
        }

        if ($request->isTokenPayment()) {
            $this->assertNonSecure();

            return $this->payStoredCard($request, $orderId);
        }

        if ($request->card !== null) {
            $this->assertNonSecure();

            return $this->sale($request, $orderId, false);
        }

        $successUrl = trim((string) ($this->config['success_url'] ?? ''));
        $errorUrl = trim((string) ($this->config['error_url'] ?? ''));
        if ($successUrl === '' || $errorUrl === '') {
            throw new PaymentException('Param pay() requires config success_url and error_url; otherwise use createPaymentForm().');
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
            resultDetail: 'Param 3D Host form is ready; collection completes after callback verification.',
            raw: ['action' => $form->action, 'fields' => $form->fields, 'html' => $form->html, 'orderId' => $form->orderId],
            installment: max(1, $request->installment),
        );
    }

    public function preAuth(PreAuthRequest $request): PreAuthResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param preAuth().');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Param amount must be greater than 0.');
        }
        if ($request->card === null) {
            throw new PaymentException('Param preAuth() requires card.');
        }
        $this->assertNonSecure();
        $paid = $this->sale(new PaymentRequest(
            amount: $request->amount,
            currency: $request->currency,
            card: $request->card,
            order: new Order($orderId),
            customer: $request->customer,
            clientIp: $request->clientIp,
            installment: $request->installment,
        ), $orderId, true);

        return new PreAuthResponse(
            success: $paid->success,
            status: $paid->success ? TransactionStatus::Authorized : TransactionStatus::Failed,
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
        $orderId = trim($request->referenceTransactionId);
        if ($request->amount <= 0) {
            throw new CaptureException('Param capture amount must be greater than 0.');
        }
        $body = $this->soap('TP_Islem_Odeme_OnProv_Kapa', $this->account() + [
            'Prov_ID' => '',
            'Prov_Tutar' => ParamXml::paymentAmount($request->amount),
            'Siparis_ID' => $orderId,
        ]);
        $result = ParamXml::result($body, 'TP_Islem_Odeme_OnProv_Kapa');
        $success = ParamXml::sonuc($result) > 0;
        $response = new CaptureResponse(
            success: $success,
            status: $success ? TransactionStatus::Captured : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Bank_Trans_ID'] ?? null) ?? $orderId,
            orderId: $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Bank_HostRefNum'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
        );
        if (!$response->success) {
            throw new CaptureException($response->resultDetail ?: 'Param capture failed.', $body);
        }

        return $response;
    }

    public function createPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        if ($this->terminalId === '') {
            throw new PaymentException('Param 3D Host requires config terminal_id.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Param amount must be greater than 0.');
        }
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param payment form.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $currency = ParamXml::currency($request->currency);
        $fields = [
            'Borclu_Tutar' => 'r|' . ParamXml::paymentAmount($request->amount),
            'Borclu_Odeme_Tip' => 'r|Diğer',
            'Borclu_AdSoyad' => 'r|',
            'Borclu_Aciklama' => 'r|',
            'Return_URL' => 'r|' . $request->successUrl,
            'Islem_ID' => $orderId,
            'Borclu_Kisi_TC' => '',
            'Terminal_ID' => $this->terminalId,
            'Borclu_GSM' => 'r|',
            'Taksit' => '1',
        ];
        if ($currency !== ParamCurrency::Try) {
            $fields['Doviz_Kodu'] = $currency->code();
        }
        $xml = ParamXml::encode('TO_Pre_Encrypting_OOS', $fields, self::NS_HOST, [
            'CLIENT_CODE' => $this->clientCode,
            'CLIENT_USERNAME' => $this->username,
            'CLIENT_PASSWORD' => $this->password,
        ]);
        $raw = $this->http->post($this->endpoint('host_api'), $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'text/xml, application/xml, */*',
        ]);
        $body = ParamXml::decode($raw);
        $token = ParamXml::stringOrNull($body['TO_Pre_Encrypting_OOSResponse']['TO_Pre_Encrypting_OOSResult'] ?? null);
        if ($token === null || base64_decode($token, true) === false) {
            throw new PaymentException($token ?: 'Param 3D Host token request failed.', $body);
        }
        $action = $this->endpoint('host');
        $query = ['s' => $token];
        $html = $this->getForm($action, $query);

        return new PaymentFormResponse(
            action: $action,
            html: $html,
            fields: $query,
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

        $this->assertHostCallback($request->payload, $request->orderId);
        $success = ParamXml::sonuc($request->payload) > 0 && (int) ($request->payload['TURKPOS_RETVAL_Dekont_ID'] ?? 0) > 0;

        return new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($request->payload['TURKPOS_RETVAL_Islem_ID'] ?? null),
            orderId: $request->orderId,
            authCode: null,
            rrn: ParamXml::stringOrNull($request->payload['TURKPOS_RETVAL_Dekont_ID'] ?? null),
            resultCode: (string) ParamXml::sonuc($request->payload),
            resultDetail: ParamXml::stringOrNull($request->payload['TURKPOS_RETVAL_Sonuc_Str'] ?? null),
            raw: $request->payload,
        );
    }

    public function createThreeDForm(ThreeDFormRequest $request): ThreeDFormResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param 3D form.');
        }
        if ($request->amount <= 0) {
            throw new PaymentException('Param amount must be greater than 0.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $this->assertHttpsUrl($request->failureUrl, 'failureUrl');
        $currency = ParamXml::currency($request->currency);
        $amount = ParamXml::paymentAmount($request->amount);
        $installment = ParamXml::installment($request->installment);
        $operation = $currency === ParamCurrency::Try ? 'TP_WMD_UCD' : 'TP_Islem_Odeme_WD';
        $fields = $this->cardFields($request->card, $orderId, $amount, $installment, $request->clientIp) + [
            'Islem_Guvenlik_Tip' => '3D',
            'Basarili_URL' => $request->successUrl,
            'Hata_URL' => $request->failureUrl,
        ];
        if ($currency !== ParamCurrency::Try) {
            $fields['Doviz_Kodu'] = $currency->code();
            $fields['Islem_Hash'] = $this->hash->foreignOrPreAuth(
                $this->clientCode,
                $this->guid,
                $amount,
                $amount,
                $orderId,
                $request->failureUrl,
                $request->successUrl,
            );
        } else {
            $fields['Islem_Hash'] = $this->hash->tryPayment(
                $this->clientCode,
                $this->guid,
                $installment,
                $amount,
                $amount,
                $orderId,
            );
        }
        $body = $this->soap($operation, $fields);
        $result = ParamXml::result($body, $operation);
        $html = ParamXml::stringOrNull($result['UCD_HTML'] ?? null);
        $url = ParamXml::stringOrNull($result['UCD_URL'] ?? null);
        if ($html === null && $url !== null) {
            $html = $this->formBuilder->build($url, [], 'Param');
        }
        if ($html === null) {
            throw new PaymentException(ParamXml::stringOrNull($result['Sonuc_Str'] ?? null) ?: 'Param 3D form could not be created.', $body);
        }

        return new ThreeDFormResponse(
            enrolled: true,
            status: 'Y',
            acsUrl: $url,
            paReq: null,
            md: ParamXml::stringOrNull($result['Islem_GUID'] ?? null),
            verifyEnrollmentRequestId: $request->verifyEnrollmentRequestId ?: $orderId,
            html: $html,
            fields: [],
            raw: $body,
        );
    }

    public function verify(VerifyRequest $request): VerifyResponse
    {
        $payload = $request->payload;
        if (isset($payload['TURKPOS_RETVAL_Hash'])) {
            $this->assertHostCallback($payload, $request->verifyEnrollmentRequestId);
            $success = ParamXml::sonuc($payload) > 0 && (int) ($payload['TURKPOS_RETVAL_Dekont_ID'] ?? 0) > 0;

            return new VerifyResponse(
                success: $success,
                status: $success ? 'authenticated' : 'failed',
                mdStatus: ParamXml::stringOrNull($payload['TURKPOS_RETVAL_Sonuc'] ?? null),
                eci: null,
                cavv: null,
                mpiTransactionId: $success ? $request->verifyEnrollmentRequestId : null,
                raw: $payload,
                amount: $request->amount,
                currency: $request->currency,
                installment: $request->installment ?? 1,
            );
        }

        $orderId = trim((string) ($payload['orderId'] ?? $request->verifyEnrollmentRequestId));
        if ($orderId !== $request->verifyEnrollmentRequestId) {
            throw new VerificationException('Param callback orderId does not match.', $payload);
        }
        $expected = $this->hash->threeD(
            (string) ($payload['islemGUID'] ?? ''),
            (string) ($payload['md'] ?? ''),
            (string) ($payload['mdStatus'] ?? ''),
            $orderId,
            $this->guid,
        );
        if (!$this->hash->verify((string) ($payload['islemHash'] ?? ''), $expected)) {
            throw new VerificationException('Param callback hash is invalid.', $payload);
        }
        $success = (string) ($payload['mdStatus'] ?? '') === '1';

        return new VerifyResponse(
            success: $success,
            status: $success ? 'authenticated' : 'failed',
            mdStatus: ParamXml::stringOrNull($payload['mdStatus'] ?? null),
            eci: null,
            cavv: $success ? ParamXml::stringOrNull($payload['md'] ?? null) : null,
            mpiTransactionId: $success ? ParamXml::stringOrNull($payload['islemGUID'] ?? null) : null,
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
            throw new QueryException('orderId is required for Param query.');
        }
        $body = $this->soap('TP_Islem_Sorgulama4', $this->account() + ['Siparis_ID' => $orderId]);
        $result = ParamXml::result($body, 'TP_Islem_Sorgulama4');
        if ($result === []) {
            throw new QueryException('Param query response is unreadable; the result is uncertain.', $body);
        }
        $success = ParamXml::sonuc($result) > 0;
        $info = is_array($result['DT_Bilgi'] ?? null) ? $result['DT_Bilgi'] : [];
        $amount = ParamXml::amountToMinor($info['Toplam_Tutar'] ?? null);
        if ($success && $request->amount !== null && $amount !== null && $amount !== $request->amount) {
            throw new QueryException('Param query amount does not match.', $body);
        }

        return new QueryResponse(
            success: $success,
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? $info['Durum'] ?? null),
            transactions: $success ? [[
                'orderId' => ParamXml::stringOrNull($info['Siparis_ID'] ?? null) ?? $orderId,
                'transactionid' => ParamXml::stringOrNull($info['Bank_Trans_ID'] ?? null),
                'authCode' => ParamXml::stringOrNull($info['Bank_AuthCode'] ?? null),
                'amount' => $amount,
                'remainingAmount' => $amount,
                'status' => ParamXml::stringOrNull($info['Durum'] ?? null),
            ]] : [],
            raw: $body,
            pending: false,
            status: $success ? strtolower((string) ($info['Durum'] ?? 'paid')) : 'failed',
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
            throw new RefundException('Param refund amount must be greater than 0.');
        }

        return $this->cancelOrRefund($orderId, $amount, 'IADE', RefundResponse::class);
    }

    public function partialRefund(PartialRefundRequest $request): PartialRefundResponse
    {
        $orderId = trim((string) ($request->orderId ?: $request->referenceTransactionId));
        if ($request->amount <= 0) {
            throw new RefundException('Param refund amount must be greater than 0.');
        }

        return $this->cancelOrRefund($orderId, $request->amount, 'IADE', PartialRefundResponse::class);
    }

    public function cancel(CancelRequest $request): CancelResponse
    {
        $orderId = trim($request->referenceTransactionId);
        $query = $this->query(new QueryRequest(orderId: $orderId));
        $amount = is_int($query->transactions[0]['amount'] ?? null) ? $query->transactions[0]['amount'] : 0;
        if ($amount <= 0) {
            throw new CancelException('Param cancel requires a successful query amount.', $query->raw);
        }

        return $this->cancelOrRefund($orderId, $amount, 'IPTAL', CancelResponse::class);
    }

    public function createCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        $customerNumber = trim($request->customerNumber);
        if ($customerNumber === '') {
            throw new PaymentException('Param customerNumber is required.');
        }

        return new CustomerResponse(
            success: true,
            customerNumber: $customerNumber,
            alreadyExists: false,
            resultCode: 'success',
            resultDetail: 'Param kart saklama müşteri kaydı yereldir; KS_Kart_Ekle KK_Islem_ID kullanır.',
        );
    }

    public function updateCustomer(CreateCustomerRequest $request): CustomerResponse
    {
        return $this->createCustomer($request);
    }

    public function tokenize(TokenizeRequest $request): TokenizeResponse
    {
        $customerNumber = trim($request->customerNumber);
        if ($customerNumber === '') {
            throw new PaymentException('Param KK_Islem_ID / customerNumber is required to store a card.');
        }
        $card = $request->card;
        $body = $this->soapKs('KS_Kart_Ekle', $this->account() + [
            'KK_Sahibi' => (string) ($card->holderName ?? 'Card Holder'),
            'KK_No' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'KK_SK_Ay' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'KK_SK_Yil' => strlen(preg_replace('/\D+/', '', $card->expireYear) ?? '') === 2 ? '20' . $card->expireYear : $card->expireYear,
            'KK_Kart_Adi' => (string) ($this->config['card_alias'] ?? $card->holderName ?? ''),
            'KK_Islem_ID' => $customerNumber,
        ]);
        $result = ParamXml::result($body, 'KS_Kart_Ekle');
        $success = ParamXml::sonuc($result) > 0;
        $response = new TokenizeResponse(
            success: $success,
            customerNumber: $customerNumber,
            panCode: ParamXml::stringOrNull($result['KS_GUID'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Param card storage failed.', $body);
        }

        return $response;
    }

    public function updateCard(UpdateCardRequest $request): TokenizeResponse
    {
        throw new PaymentException('Param does not support stored card update; delete and tokenize again.');
    }

    public function listCards(ListCardsRequest $request): ListCardsResponse
    {
        $customerNumber = trim($request->customerNumber);
        $body = $this->soapKs('KS_Kart_Liste', $this->account() + [
            'KK_Kart_Adi' => (string) ($request->panCode ?? $this->config['card_alias'] ?? ''),
            'KK_Islem_ID' => $customerNumber,
        ]);
        $result = ParamXml::result($body, 'KS_Kart_Liste');
        if (ParamXml::sonuc($result) <= 0) {
            throw new PaymentException(ParamXml::stringOrNull($result['Sonuc_Str'] ?? null) ?: 'Param card list failed.', $body);
        }

        $cards = [];
        foreach ($this->infoRows($result['DT_Bilgi'] ?? null) as $detail) {
            $cards[] = new StoredCard(
                customerNumber: $customerNumber,
                panCode: ParamXml::stringOrNull($detail['KS_GUID'] ?? $detail['KK_GUID'] ?? null),
                panMasked: ParamXml::stringOrNull($detail['KK_No'] ?? null),
                expireDate: ParamXml::stringOrNull($detail['KK_SK'] ?? null),
                cardHolderName: ParamXml::stringOrNull($detail['Kart_Adi'] ?? null),
                isActive: true,
            );
        }

        return new ListCardsResponse(
            success: true,
            customerNumber: $customerNumber,
            cards: $cards,
            pageIndex: $request->pageIndex,
            pageSize: $request->pageSize,
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
        );
    }

    public function deleteCard(DeleteCardRequest $request): DeleteCardResponse
    {
        $body = $this->soapKs('KS_Kart_Sil', [
            'G' => $this->account()['G'],
            'KS_GUID' => $request->panCode,
            'KK_Islem_ID' => $request->customerNumber,
        ]);
        $result = ParamXml::result($body, 'KS_Kart_Sil');
        $success = ParamXml::sonuc($result) > 0;
        if (!$success) {
            throw new PaymentException(ParamXml::stringOrNull($result['Sonuc_Str'] ?? null) ?: 'Param card delete failed.', $body);
        }

        return new DeleteCardResponse(
            success: true,
            customerNumber: $request->customerNumber,
            panCode: $request->panCode,
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
        );
    }

    public function queryInstallments(InstallmentQueryRequest $request): InstallmentQueryResponse
    {
        $rates = $this->installmentRates();
        $success = ParamXml::sonuc($rates) > 0 || isset($rates['DT_Bilgi']);
        $sonucStr = $rates['Sonuc_Str'] ?? '';
        if (!$success && $sonucStr !== '') {
            throw new QueryException(ParamXml::stringOrNull($sonucStr) ?: 'Param installment query failed.', $rates);
        }
        $vftAmount = $this->installmentTotal($request->amount, $request->installment, $rates);

        return new InstallmentQueryResponse(
            success: true,
            installment: $request->installment,
            amount: $request->amount,
            vftAmount: $vftAmount,
            currency: ($paramCurrency = ParamCurrency::tryFromRequest($request->currency)) !== null ? $paramCurrency->value : $request->currency,
            transactionId: $request->transactionId,
            resultCode: (string) ParamXml::sonuc($rates) ?: '1',
            resultDetail: ParamXml::stringOrNull($rates['Sonuc_Str'] ?? null) ?? 'success',
            raw: $rates,
        );
    }

    public function vftPay(PaymentRequest $request): PaymentResponse
    {
        return $this->pay($request);
    }

    public function queryBin(string $binNumber, ?string $conversationId = null): array
    {
        $bin = preg_replace('/\D+/', '', $binNumber) ?? $binNumber;
        $body = $this->soap('BIN_SanalPos', [
            'G' => $this->account()['G'],
            'BIN' => $bin,
        ]);

        return ParamXml::result($body, 'BIN_SanalPos') + ['_raw' => $body];
    }

    public function installmentRates(?string $requestId = null): array
    {
        $body = $this->soap('TP_Ozel_Oran_SK_Liste', $this->account());

        return ParamXml::result($body, 'TP_Ozel_Oran_SK_Liste') + ['_raw' => $body];
    }

    public function companyRates(): array
    {
        $body = $this->soap('TP_Ozel_Oran_Liste', $this->account());

        return ParamXml::result($body, 'TP_Ozel_Oran_Liste') + ['_raw' => $body];
    }

    /**
     * @param array<int|string, mixed> $rates
     * @return array<string, mixed>
     */
    public function updateSpecialRates(string $rateId, array $rates): array
    {
        $fields = $this->account() + ['Ozel_Oran_SK_ID' => $rateId];
        for ($i = 1; $i <= 12; $i++) {
            $key = 'MO_' . $i;
            $fields[$key] = (string) ($rates[$key] ?? $rates[$i] ?? $rates['MO_' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)] ?? '-1');
        }
        $body = $this->soap('TP_Ozel_Oran_SK_Guncelle', $fields);

        return ParamXml::result($body, 'TP_Ozel_Oran_SK_Guncelle') + ['_raw' => $body];
    }

    public function payLegacy(PaymentRequest $request): PaymentResponse
    {
        return $this->saleWithOperation($request, 'TP_Islem_Odeme');
    }

    public function payPosOdeme(PaymentRequest $request): PaymentResponse
    {
        return $this->saleWithOperation($request, 'Pos_Odeme');
    }

    public function payWns(PaymentRequest $request): PaymentResponse
    {
        return $this->saleWithOperation($request, 'TP_Islem_Odeme_WNS');
    }

    public function queryByReceipt(string $dekontId, ?string $orderId = null, ?string $islemId = null): array
    {
        $body = $this->soap('TP_Islem_Sorgulama', $this->account() + [
            'Dekont_ID' => $dekontId,
            'Siparis_ID' => (string) ($orderId ?? ''),
            'Islem_ID' => (string) ($islemId ?? ''),
        ]);

        return ParamXml::result($body, 'TP_Islem_Sorgulama') + ['_raw' => $body];
    }

    public function cancelByReceipt(string $dekontId, string $status = 'IPTAL'): array
    {
        $body = $this->soap('TP_Islem_Iptal_Iade', $this->account() + [
            'Durum' => $status,
            'Dekont_ID' => $dekontId,
        ]);

        return ParamXml::result($body, 'TP_Islem_Iptal_Iade') + ['_raw' => $body];
    }

    public function refundByReceipt(string $dekontId, int $amount, string $status = 'IADE'): array
    {
        $body = $this->soap('TP_Islem_Iptal_Iade_Kismi', $this->account() + [
            'Durum' => $status,
            'Dekont_ID' => $dekontId,
            'Tutar' => ParamXml::refundAmount($amount),
        ]);

        return ParamXml::result($body, 'TP_Islem_Iptal_Iade_Kismi') + ['_raw' => $body];
    }

    public function transactionHistory(string $startDate, string $endDate, ?string $type = null, ?string $status = null): array
    {
        $body = $this->soap('TP_Islem_Izleme', $this->account() + [
            'Tarih_Bas' => $startDate,
            'Tarih_Bit' => $endDate,
            'Islem_Tip' => (string) ($type ?? ''),
            'Islem_Durum' => (string) ($status ?? ''),
        ]);

        return ParamXml::result($body, 'TP_Islem_Izleme') + ['_raw' => $body];
    }

    public function sendReceipt(string $dekontId, string $email): array
    {
        $body = $this->soap('TP_Islem_Dekont_Gonder', $this->account() + [
            'Dekont_ID' => $dekontId,
            'E_Posta' => $email,
        ]);

        return ParamXml::result($body, 'TP_Islem_Dekont_Gonder') + ['_raw' => $body];
    }

    public function etsKontrol(string $kisiTc): array
    {
        $body = $this->soapHost('ETS_Kontrol', ['Kisi_TC' => $kisiTc]);

        return ParamXml::result($body, 'ETS_Kontrol') + ['_raw' => $body];
    }

    public function createSharedPaymentForm(PaymentFormRequest $request): PaymentFormResponse
    {
        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param shared payment form.');
        }
        $this->assertHttpsUrl($request->successUrl, 'successUrl');
        $fields = [
            'GUID' => $this->guid,
            'Borclu_Kisi_TC' => (string) ($this->config['identity'] ?? ''),
            'Borclu_Aciklama' => 'e|' . $orderId,
            'Borclu_Tutar' => 'e|' . ParamXml::paymentAmount($request->amount),
            'Borclu_GSM' => 'e|' . (string) ($this->config['gsm'] ?? ''),
            'Borclu_Odeme_Tip' => 'e|Diğer',
            'Borclu_AdSoyad' => 'e|' . (string) ($request->buyer['name'] ?? ''),
            'Return_URL' => $request->successUrl,
            'Islem_ID' => $orderId,
            'Terminal_ID' => $this->terminalId,
        ];
        $body = $this->soapHost('TO_Pre_Encrypting_OrtakOdeme', $fields);
        $token = ParamXml::stringOrNull($body['TO_Pre_Encrypting_OrtakOdemeResponse']['TO_Pre_Encrypting_OrtakOdemeResult'] ?? null);
        if ($token === null || base64_decode($token, true) === false) {
            throw new PaymentException($token ?: 'Param shared payment token request failed.', $body);
        }
        $action = $this->endpoint('host');
        $query = ['s' => $token];

        return new PaymentFormResponse(
            action: $action,
            html: $this->getForm($action, $query),
            fields: $query,
            orderId: $orderId,
            amount: $request->amount,
        );
    }

    public function sharedPaymentList(string $startDate, string $endDate, ?string $terminalId = null, ?string $kisiTc = null): array
    {
        $body = $this->soapHost('TO_Tahsilat_Liste_OrtakOdeme', [
            'Terminal_ID' => (string) ($terminalId ?? $this->terminalId),
            'Kisi_TC' => (string) ($kisiTc ?? ''),
            'Tarih_Bas' => $startDate,
            'Tarih_Bit' => $endDate,
        ]);

        return ParamXml::result($body, 'TO_Tahsilat_Liste_OrtakOdeme') + ['_raw' => $body];
    }

    public function sendHostReceipt(string $dekontId, string $email, ?string $clientIp = null): array
    {
        $body = $this->soapHost('TO_Dekont_Islem', [
            'Dekont_ID' => $dekontId,
            'E_Posta' => $email,
            'IP_Adr' => $clientIp ?? $this->clientIp,
        ]);

        return ParamXml::result($body, 'TO_Dekont_Islem') + ['_raw' => $body];
    }

    public function instructionPreview(array $payload): array
    {
        return $this->talimat('Param_Talimat_Onizleme', $payload);
    }

    public function instructionSave(array $payload): array
    {
        return $this->talimat('Param_Talimat_Kaydet', $payload);
    }

    public function instructionList(array $payload): array
    {
        return $this->talimat('Param_Talimat_Liste', $payload);
    }

    public function instructionDetail(array $payload): array
    {
        return $this->talimat('Param_Talimat_Detay', $payload);
    }

    public function instructionActivate(array $payload): array
    {
        return $this->talimat('Param_Talimat_Aktif_Yap', $payload);
    }

    public function instructionDeactivate(array $payload): array
    {
        return $this->talimat('Param_Talimat_Pasif_Yap', $payload);
    }

    public function encryptInstructionCard(string $cardNumber, string $merchantUid): array
    {
        $body = $this->soapOn('talimat', 'Param_Talimat_KartNo_Sifrele', [
            'G' => $this->account()['G'],
            'd' => [
                'Veri' => preg_replace('/\D+/', '', $cardNumber) ?? $cardNumber,
                'M_UID' => $merchantUid,
            ],
        ], self::NS_TALIMAT);
        $result = ParamXml::result($body, 'Param_Talimat_KartNo_Sifrele');
        if ($result === []) {
            $rawResult = $body['Param_Talimat_KartNo_SifreleResponse']['Param_Talimat_KartNo_SifreleResult'] ?? null;
            if (is_string($rawResult) && $rawResult !== '') {
                $result = ['Result' => $rawResult];
            }
        }

        return $result + ['_raw' => $body];
    }

    private function payStoredCard(PaymentRequest $request, string $orderId): PaymentResponse
    {
        $amount = ParamXml::paymentAmount($request->amount);
        $installment = ParamXml::installment($request->installment);
        $failUrl = (string) ($this->config['error_url'] ?? 'https://merchant.example/fail');
        $successUrl = (string) ($this->config['success_url'] ?? 'https://merchant.example/ok');
        $body = $this->soapKs('KS_Tahsilat', $this->account() + [
            'KS_GUID' => (string) $request->panCode,
            'CVV' => (string) (($request->card !== null ? $request->card->cvv : null) ?? ''),
            'KK_Sahibi_GSM' => (string) ($this->config['gsm'] ?? ''),
            'Hata_URL' => $failUrl,
            'Basarili_URL' => $successUrl,
            'Siparis_ID' => $orderId,
            'Siparis_Aciklama' => (string) ($this->config['order_description'] ?? ''),
            'Taksit' => $installment,
            'Islem_Tutar' => $amount,
            'Toplam_Tutar' => $amount,
            'Islem_Guvenlik_Tip' => 'NS',
            'Islem_ID' => $orderId,
            'IPAdr' => $request->clientIp ?? $this->clientIp,
            'Ref_URL' => '',
            'Data1' => '',
            'Data2' => '',
            'Data3' => '',
            'Data4' => '',
            'KK_Islem_ID' => (string) $request->customerNumber,
        ]);
        $result = ParamXml::result($body, 'KS_Tahsilat');
        $ucd = strtoupper((string) ($result['UCD_URL'] ?? ''));
        $success = ParamXml::sonuc($result) > 0 && (int) ($result['Islem_ID'] ?? 0) > 0 && ($ucd === '' || $ucd === 'NONSECURE');
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Islem_ID'] ?? null) ?? $orderId,
            orderId: ParamXml::stringOrNull($result['Siparis_ID'] ?? null) ?? $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Islem_ID'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
            installment: max(1, $request->installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Param stored card sale failed.', $body);
        }

        return $response;
    }

    private function saleWithOperation(PaymentRequest $request, string $operation): PaymentResponse
    {
        $orderId = trim((string) ($request->order !== null ? $request->order->id : ''));
        if ($orderId === '') {
            throw new PaymentException('order.id is required for Param sale.');
        }
        $card = $request->card;
        if ($card === null) {
            throw new PaymentException('Param sale requires card.');
        }
        $this->assertNonSecure();
        $amount = ParamXml::paymentAmount($request->amount);
        $installment = ParamXml::installment($request->installment);
        $failUrl = (string) ($this->config['error_url'] ?? 'https://merchant.example/fail');
        $successUrl = (string) ($this->config['success_url'] ?? 'https://merchant.example/ok');
        $fields = $this->cardFields($card, $orderId, $amount, $installment, $request->clientIp) + [
            'Hata_URL' => $failUrl,
            'Basarili_URL' => $successUrl,
            'Siparis_Aciklama' => (string) ($this->config['order_description'] ?? ''),
            'Ref_URL' => '',
            'Data1' => '',
            'Data2' => '',
            'Data3' => '',
            'Data4' => '',
            'Data5' => '',
            'Islem_Hash' => $this->hash->tryPayment(
                $this->clientCode,
                $this->guid,
                $installment,
                $amount,
                $amount,
                $orderId,
            ),
        ];
        if ($operation === 'TP_Islem_Odeme' || $operation === 'TP_Islem_Odeme_WNS') {
            $fields['SanalPOS_ID'] = (string) ($this->config['sanalpos_id'] ?? $this->config['virtual_pos_id'] ?? '');
        }
        if ($operation !== 'TP_Islem_Odeme') {
            $fields['Islem_Guvenlik_Tip'] = 'NS';
        }
        if ($operation === 'Pos_Odeme') {
            $fields += [
                'Data6' => '',
                'Data7' => '',
                'Data8' => '',
                'Data9' => '',
                'Data10' => '',
            ];
        }
        $body = $this->soap($operation, $fields);
        $result = ParamXml::result($body, $operation);
        $success = ParamXml::sonuc($result) > 0 && (int) ($result['Islem_ID'] ?? $result['Dekont_ID'] ?? 0) > 0;
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Bank_Trans_ID'] ?? $result['Islem_ID'] ?? $result['Dekont_ID'] ?? null) ?? $orderId,
            orderId: ParamXml::stringOrNull($result['Siparis_ID'] ?? null) ?? $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Bank_HostRefNum'] ?? $result['Dekont_ID'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? $result['Bank_HostMsg'] ?? null),
            raw: $body,
            installment: max(1, $request->installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Param sale failed.', $body);
        }

        return $response;
    }

    private function sale(PaymentRequest $request, string $orderId, bool $preAuth): PaymentResponse
    {
        $card = $request->card;
        if ($card === null) {
            throw new PaymentException('Param sale requires card.');
        }
        $currency = ParamXml::currency($request->currency);
        $amount = ParamXml::paymentAmount($request->amount);
        $installment = ParamXml::installment($request->installment);
        $operation = $preAuth
            ? 'TP_Islem_Odeme_OnProv_WMD'
            : ($currency === ParamCurrency::Try ? 'TP_WMD_UCD' : 'TP_Islem_Odeme_WD');
        $fields = $this->cardFields($card, $orderId, $amount, $installment, $request->clientIp) + [
            'Islem_Guvenlik_Tip' => 'NS',
        ];
        $failUrl = (string) ($this->config['error_url'] ?? 'https://merchant.example/fail');
        $successUrl = (string) ($this->config['success_url'] ?? 'https://merchant.example/ok');
        if ($currency !== ParamCurrency::Try || $preAuth) {
            if ($currency !== ParamCurrency::Try) {
                $fields['Doviz_Kodu'] = $currency->code();
            }
            $fields['Basarili_URL'] = $successUrl;
            $fields['Hata_URL'] = $failUrl;
            $fields['Islem_Hash'] = $this->hash->foreignOrPreAuth(
                $this->clientCode,
                $this->guid,
                $amount,
                $amount,
                $orderId,
                $failUrl,
                $successUrl,
            );
        } else {
            $fields['Islem_Hash'] = $this->hash->tryPayment(
                $this->clientCode,
                $this->guid,
                $installment,
                $amount,
                $amount,
                $orderId,
            );
        }
        $body = $this->soap($operation, $fields);
        $result = ParamXml::result($body, $operation);
        $success = ParamXml::sonuc($result) > 0 && (int) ($result['Islem_ID'] ?? 0) > 0;
        $response = new PaymentResponse(
            success: $success,
            status: $success ? ($preAuth ? TransactionStatus::Authorized : TransactionStatus::Paid) : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Bank_Trans_ID'] ?? $result['Islem_ID'] ?? null) ?? $orderId,
            orderId: ParamXml::stringOrNull($result['Siparis_ID'] ?? null) ?? $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Bank_HostRefNum'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? $result['Bank_HostMsg'] ?? null),
            raw: $body,
            installment: max(1, $request->installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Param sale failed.', $body);
        }

        return $response;
    }

    private function completeThreeD(string $orderId, string $islemGuid, string $md, int $installment): PaymentResponse
    {
        $body = $this->soap('TP_WMD_Pay', $this->account() + [
            'UCD_MD' => $md,
            'Islem_GUID' => $islemGuid,
            'Siparis_ID' => $orderId,
        ]);
        $result = ParamXml::result($body, 'TP_WMD_Pay');
        $success = ParamXml::sonuc($result) > 0 && (int) ($result['Dekont_ID'] ?? 0) > 0;
        $response = new PaymentResponse(
            success: $success,
            status: $success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Bank_Trans_ID'] ?? null) ?? $orderId,
            orderId: ParamXml::stringOrNull($result['Siparis_ID'] ?? null) ?? $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Bank_HostRefNum'] ?? $result['Dekont_ID'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Ack'] ?? $result['Bank_HostMsg'] ?? null),
            raw: $body,
            installment: max(1, $installment),
        );
        if (!$response->success) {
            throw new PaymentException($response->resultDetail ?: 'Param 3D provision failed.', $body);
        }

        return $response;
    }

    /**
     * @template T of RefundResponse|CancelResponse
     * @param class-string<T> $class
     * @return T
     */
    private function cancelOrRefund(string $orderId, int $amount, string $status, string $class): RefundResponse|CancelResponse
    {
        $body = $this->soap('TP_Islem_Iptal_Iade_Kismi2', $this->account() + [
            'Durum' => $status,
            'Siparis_ID' => $orderId,
            'Tutar' => ParamXml::refundAmount($amount),
        ]);
        $result = ParamXml::result($body, 'TP_Islem_Iptal_Iade_Kismi2');
        $success = ParamXml::sonuc($result) > 0;
        $txStatus = $status === 'IPTAL' ? TransactionStatus::Cancelled : TransactionStatus::Refunded;
        $response = new $class(
            success: $success,
            status: $success ? $txStatus : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($result['Bank_Trans_ID'] ?? null) ?? $orderId,
            orderId: $orderId,
            authCode: ParamXml::stringOrNull($result['Bank_AuthCode'] ?? null),
            rrn: ParamXml::stringOrNull($result['Bank_HostRefNum'] ?? null),
            resultCode: (string) ParamXml::sonuc($result),
            resultDetail: ParamXml::stringOrNull($result['Sonuc_Str'] ?? null),
            raw: $body,
        );
        if (!$response->success) {
            $message = $response->resultDetail ?: 'Param ' . strtolower($status) . ' failed.';
            throw $status === 'IPTAL' ? new CancelException($message, $body) : new RefundException($message, $body);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function cardFields(Card $card, string $orderId, string $amount, string $installment, ?string $clientIp): array
    {
        return $this->account() + [
            'Islem_ID' => $orderId,
            'IPAdr' => $clientIp ?? $this->clientIp,
            'Siparis_ID' => $orderId,
            'Islem_Tutar' => $amount,
            'Toplam_Tutar' => $amount,
            'Taksit' => $installment,
            'KK_Sahibi' => (string) ($card->holderName ?? 'Card Holder'),
            'KK_No' => preg_replace('/\D+/', '', $card->number) ?? $card->number,
            'KK_SK_Ay' => str_pad((string) ((int) $card->expireMonth), 2, '0', STR_PAD_LEFT),
            'KK_SK_Yil' => strlen(preg_replace('/\D+/', '', $card->expireYear) ?? '') === 2 ? '20' . $card->expireYear : $card->expireYear,
            'KK_CVC' => (string) ($card->cvv ?? ''),
            'KK_Sahibi_GSM' => (string) ($this->config['gsm'] ?? ''),
        ];
    }

    /**
     * @return array{G: array{CLIENT_CODE: string, CLIENT_USERNAME: string, CLIENT_PASSWORD: string}, GUID: string}
     */
    private function account(): array
    {
        return [
            'G' => [
                'CLIENT_CODE' => $this->clientCode,
                'CLIENT_USERNAME' => $this->username,
                'CLIENT_PASSWORD' => $this->password,
            ],
            'GUID' => $this->guid,
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function soap(string $operation, array $fields): array
    {
        return $this->soapOn('api', $operation, $fields, self::NS_POS);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function soapKs(string $operation, array $fields): array
    {
        return $this->soapOn('ks', $operation, $fields, self::NS_KS);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function soapHost(string $operation, array $fields): array
    {
        return $this->soapOn('host_api', $operation, $fields, self::NS_HOST, [
            'CLIENT_CODE' => $this->clientCode,
            'CLIENT_USERNAME' => $this->username,
            'CLIENT_PASSWORD' => $this->password,
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string>|null $header
     * @return array<string, mixed>
     */
    private function soapOn(string $endpointKey, string $operation, array $fields, string $xmlns, ?array $header = null): array
    {
        $xml = ParamXml::encode($operation, $fields, $xmlns, $header);
        $raw = $this->http->post($this->endpoint($endpointKey), $xml, [
            'Content-Type' => 'text/xml; charset=utf-8',
            'Accept' => 'text/xml, application/xml, */*',
        ]);
        $body = ParamXml::decode($raw);
        if ($body === []) {
            throw new GatewayException('Param SOAP response is unreadable.', ['_body' => $raw]);
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function talimat(string $operation, array $payload): array
    {
        $fields = ['G' => $this->account()['G']];
        $veri = trim((string) ($payload['Veri'] ?? $payload['veri'] ?? $this->config['talimat_veri'] ?? ''));
        $merchantUid = trim((string) ($payload['M_UID'] ?? $payload['m_uid'] ?? $this->config['merchant_uid'] ?? ''));
        if ($veri === '' || $merchantUid === '') {
            throw new PaymentException('Param talimat requires Veri and M_UID.');
        }
        $fields['S'] = [
            'Veri' => $veri,
            'M_UID' => $merchantUid,
        ];
        foreach ($payload as $key => $value) {
            if (in_array((string) $key, ['Veri', 'veri', 'M_UID', 'm_uid', 'S', 'G'], true)) {
                continue;
            }
            $fields[(string) $key] = $value;
        }
        $body = $this->soapOn('talimat', $operation, $fields, self::NS_TALIMAT);

        return ParamXml::result($body, $operation) + ['_raw' => $body];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function infoRows(mixed $info): array
    {
        if (!is_array($info) || $info === []) {
            return [];
        }
        if (array_is_list($info)) {
            $rows = [];
            foreach ($info as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            return $rows;
        }

        return [$info];
    }

    /**
     * @param array<string, mixed> $rates
     */
    private function installmentTotal(int $amount, int $installment, array $rates): ?int
    {
        if ($installment <= 1) {
            return $amount;
        }
        $rows = $this->infoRows($rates['DT_Bilgi'] ?? null);
        $row = $rows[0] ?? $rates;
        $key = 'MO_' . $installment;
        $padded = 'MO_' . str_pad((string) $installment, 2, '0', STR_PAD_LEFT);
        $rate = $row[$key] ?? $row[$padded] ?? null;
        if ($rate === null && array_key_exists($installment, $row)) {
            $rate = $row[$installment];
        }
        if ($rate === null || is_array($rate)) {
            return null;
        }
        $normalized = str_replace(',', '.', trim((string) $rate));
        if ($normalized === '' || $normalized === '-1' || !is_numeric($normalized)) {
            return null;
        }

        return (int) round($amount * (1 + ((float) $normalized / 100)));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assertHostCallback(array $payload, string $orderId): void
    {
        $callbackOrder = trim((string) ($payload['TURKPOS_RETVAL_Siparis_ID'] ?? ''));
        if ($callbackOrder !== '' && $callbackOrder !== $orderId) {
            throw new VerificationException('Param callback order id does not match.', $payload);
        }
        $expected = $this->hash->callback(
            $this->clientCode,
            (string) ($payload['TURKPOS_RETVAL_GUID'] ?? $this->guid),
            (string) ($payload['TURKPOS_RETVAL_Dekont_ID'] ?? ''),
            (string) ($payload['TURKPOS_RETVAL_Tahsilat_Tutari'] ?? ''),
            $callbackOrder !== '' ? $callbackOrder : $orderId,
            (string) ($payload['TURKPOS_RETVAL_Islem_ID'] ?? ''),
        );
        if (!$this->hash->verify((string) ($payload['TURKPOS_RETVAL_Hash'] ?? ''), $expected)) {
            throw new VerificationException('Param callback hash is invalid.', $payload);
        }
    }

    private function paymentFromQuery(QueryResponse $query, string $orderId): PaymentResponse
    {
        return new PaymentResponse(
            success: $query->success,
            status: $query->success ? TransactionStatus::Paid : TransactionStatus::Failed,
            transactionId: ParamXml::stringOrNull($query->transactions[0]['transactionid'] ?? null) ?? $orderId,
            orderId: $orderId,
            authCode: ParamXml::stringOrNull($query->transactions[0]['authCode'] ?? null),
            rrn: null,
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
            $endpoints['api'] = rtrim($apiBase, '/');
        }
        $hostApi = trim((string) ($this->config['host_api_url'] ?? ''));
        if ($hostApi !== '') {
            $endpoints['host_api'] = rtrim($hostApi, '/');
        }
        $host = trim((string) ($this->config['host_url'] ?? ''));
        if ($host !== '') {
            $endpoints['host'] = rtrim($host, '/');
        }
        $ks = trim((string) ($this->config['ks_url'] ?? ''));
        if ($ks !== '') {
            $endpoints['ks'] = rtrim($ks, '/');
        }
        $talimat = trim((string) ($this->config['talimat_url'] ?? ''));
        if ($talimat !== '') {
            $endpoints['talimat'] = rtrim($talimat, '/');
        }
        foreach (['api', 'ks', 'talimat', 'host_api', 'host'] as $key) {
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

        throw new GatewayException('Param config [' . $keys[0] . '] is required.');
    }

    private function assertNonSecure(): void
    {
        if (empty($this->config['allow_non_secure'])) {
            throw new PaymentException('Param non-secure sale is disabled. Complete 3D Secure or set allow_non_secure.');
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function getForm(string $action, array $fields): string
    {
        $inputs = '';
        foreach ($fields as $name => $value) {
            $inputs .= sprintf(
                '<input type="hidden" name="%s" value="%s" />',
                htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }
        $action = htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head><meta charset="utf-8"><title>Param</title></head>
<body onload="document.forms[0].submit()">
<form method="get" action="{$action}">
{$inputs}
<noscript><button type="submit">Continue</button></noscript>
</form>
</body>
</html>
HTML;
    }

    private function assertHttps(string $url): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new GatewayException('Param endpoints must use HTTPS.');
        }
    }

    private function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("Param {$field} must use HTTPS.");
        }
    }
}
