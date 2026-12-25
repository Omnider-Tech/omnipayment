<?php

declare(strict_types=1);

namespace OmniPayment\Tests\Param;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\Param\ParamCurrency;
use OmniPayment\Gateways\Param\ParamGateway;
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
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\ParamHash;
use PHPUnit\Framework\TestCase;

final class ParamGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new ParamGateway(['merchant_id' => '10738']);
    }

    public function testTestModeSelectsParamEndpoints(): void
    {
        $gateway = new ParamGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('param', $gateway->name());
        $this->assertSame('https://test-dmz.param.com.tr/turkpos.ws/service_turkpos_test.asmx', $endpoints['api']);
        $this->assertSame('https://test-dmz.param.com.tr/out.ws/service_ks.asmx', $endpoints['ks']);
        $this->assertSame('https://test-dmz.param.com.tr/param.ws/service_talimat.asmx', $endpoints['talimat']);
        $this->assertSame('https://test-pos.param.com.tr/default.aspx', $endpoints['host']);
    }

    public function testLiveModeSelectsParamEndpoints(): void
    {
        $gateway = new ParamGateway($this->config(['test_mode' => false]));
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('https://posws.param.com.tr/turkpos.ws/service_turkpos_prod.asmx', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesParam(): void
    {
        $this->assertSame('param', PaymentClient::make('param', $this->config())->gateway()->name());
        $this->assertSame('param', PaymentClient::param($this->config())->gateway()->name());
    }

    public function testCurrencyCodes(): void
    {
        $this->assertSame('1000', ParamCurrency::tryFromRequest('TRY')?->code());
        $this->assertSame('1001', ParamCurrency::tryFromRequest('USD')?->code());
        $this->assertNull(ParamCurrency::tryFromRequest('RUB'));
    }

    public function testCreateThreeDFormPostsSoapAndReturnsHtml(): void
    {
        $gateway = new ParamGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->soapResult('TP_WMD_UCD', [
                    'Sonuc' => '1',
                    'UCD_HTML' => '<html><form>3d</form></html>',
                    'Islem_GUID' => 'GUID-1',
                ])),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertStringContainsString('<form>3d</form>', $form->html);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TP_WMD_UCD', $body);
        $this->assertStringContainsString('<Islem_Tutar>149,90</Islem_Tutar>', $body);
        $this->assertStringContainsString('<Taksit>1</Taksit>', $body);
        $this->assertStringContainsString('<Islem_Guvenlik_Tip>3D</Islem_Guvenlik_Tip>', $body);
        $this->assertStringContainsString('<GUID>GUID-SECRET</GUID>', $body);
    }

    public function testVerifyAndCompleteThreeD(): void
    {
        $gateway = new ParamGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->soapResult('TP_WMD_Pay', [
                    'Sonuc' => '1',
                    'Dekont_ID' => '99',
                    'Siparis_ID' => 'SIP-10045',
                    'Bank_AuthCode' => '123456',
                    'Bank_Trans_ID' => 'TX-1',
                    'Bank_HostRefNum' => 'RRN-1',
                ])),
            ]),
        ]);

        $payload = $this->threeDPayload();
        $verify = $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
        $this->assertTrue($verify->success);
        $this->assertSame('ISLEM-1', $verify->mpiTransactionId);
        $this->assertSame('MD-VALUE', $verify->cavv);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            mpiTransactionId: $verify->mpiTransactionId,
            cavv: $verify->cavv,
        ));
        $this->assertTrue($paid->success);
        $this->assertSame(TransactionStatus::Paid, $paid->status);
        $this->assertStringContainsString('<TP_WMD_Pay', (string) $this->history[0]['request']->getBody());
    }

    public function testVerifyRejectsInvalidHash(): void
    {
        $gateway = new ParamGateway($this->config());
        $payload = $this->threeDPayload();
        $payload['islemHash'] = 'bad';

        $this->expectException(VerificationException::class);
        $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testCreatePaymentFormUsesHostToken(): void
    {
        $token = base64_encode('host-token');
        $gateway = new ParamGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->soapResult('TO_Pre_Encrypting_OOS', $token, false)),
            ]),
        ]);

        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame($token, $form->fields['s']);
        $this->assertStringContainsString('method="get"', $form->html);
        $this->assertStringContainsString('Terminal_ID', (string) $this->history[0]['request']->getBody());
    }

    public function testVerifyPaymentFormAcceptsHostCallback(): void
    {
        $gateway = new ParamGateway($this->config());
        $paid = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->hostPayload(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($paid->success);
        $this->assertSame(TransactionStatus::Paid, $paid->status);
    }

    public function testNonSecureRequiresAllowFlag(): void
    {
        $gateway = new ParamGateway($this->config());
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));
    }

    public function testNonSecureSaleAndFollowUpOperations(): void
    {
        $gateway = new ParamGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->xml($this->soapResult('TP_WMD_UCD', [
                    'Sonuc' => '1',
                    'Islem_ID' => '10',
                    'Siparis_ID' => 'SIP-10045',
                    'Bank_AuthCode' => '123456',
                    'Bank_Trans_ID' => 'TX-1',
                    'Bank_HostRefNum' => 'RRN-1',
                ])),
                $this->xml($this->queryXml()),
                $this->xml($this->soapResult('TP_Islem_Iptal_Iade_Kismi2', [
                    'Sonuc' => '1',
                    'Bank_AuthCode' => '123456',
                    'Bank_Trans_ID' => 'TX-2',
                    'Bank_HostRefNum' => 'RRN-2',
                ])),
                $this->xml($this->soapResult('TP_Islem_Iptal_Iade_Kismi2', [
                    'Sonuc' => '1',
                    'Bank_AuthCode' => '123456',
                    'Bank_Trans_ID' => 'TX-3',
                    'Bank_HostRefNum' => 'RRN-3',
                ])),
                $this->xml($this->queryXml()),
                $this->xml($this->soapResult('TP_Islem_Iptal_Iade_Kismi2', [
                    'Sonuc' => '1',
                    'Bank_AuthCode' => '123456',
                    'Bank_Trans_ID' => 'TX-4',
                    'Bank_HostRefNum' => 'RRN-4',
                ])),
                $this->xml($this->soapResult('TP_Islem_Odeme_OnProv_WMD', [
                    'Sonuc' => '1',
                    'Islem_ID' => '11',
                    'Siparis_ID' => 'SIP-PRE',
                    'Bank_AuthCode' => '654321',
                    'Bank_Trans_ID' => 'TX-5',
                ])),
                $this->xml($this->soapResult('TP_Islem_Odeme_OnProv_Kapa', [
                    'Sonuc' => '1',
                    'Bank_AuthCode' => '654321',
                    'Bank_Trans_ID' => 'TX-6',
                ])),
            ]),
        ]);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-10045'),
        ));
        $this->assertTrue($paid->success);
        $this->assertStringContainsString('<Islem_Guvenlik_Tip>NS</Islem_Guvenlik_Tip>', (string) $this->history[0]['request']->getBody());

        $query = $gateway->query(new QueryRequest(orderId: 'SIP-10045', amount: 14990));
        $this->assertTrue($query->success);
        $this->assertSame(14990, $query->transactions[0]['amount']);

        $refund = $gateway->refund(new RefundRequest(referenceTransactionId: 'SIP-10045', amount: 14990, orderId: 'SIP-10045'));
        $this->assertTrue($refund->success);
        $this->assertStringContainsString('<Tutar>149.90</Tutar>', (string) $this->history[2]['request']->getBody());

        $partial = $gateway->partialRefund(new PartialRefundRequest(referenceTransactionId: 'SIP-10045', amount: 1000, orderId: 'SIP-10045'));
        $this->assertTrue($partial->success);

        $cancel = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);

        $preAuth = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            order: new Order('SIP-PRE'),
        ));
        $this->assertTrue($preAuth->success);
        $this->assertSame(TransactionStatus::Authorized, $preAuth->status);

        $capture = $gateway->capture(new CaptureRequest(referenceTransactionId: 'SIP-PRE', amount: 14990));
        $this->assertTrue($capture->success);
        $this->assertSame(TransactionStatus::Captured, $capture->status);
    }

    public function testPostmanExtrasCoverBinRatesCardsEtsAndTalimat(): void
    {
        $token = base64_encode('shared-token');
        $gateway = new ParamGateway($this->config(['allow_non_secure' => true, 'gsm' => '5555555555']), [
            'guzzle' => $this->guzzle([
                $this->xml($this->soapResult('BIN_SanalPos', ['Sonuc' => '1', 'Kart_Banka' => 'TEST'])),
                $this->xml($this->soapResult('TP_Ozel_Oran_SK_Liste', ['Sonuc' => '1', 'Sonuc_Str' => 'OK'])),
                $this->xml('<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><TP_Ozel_Oran_SK_ListeResponse><TP_Ozel_Oran_SK_ListeResult><Sonuc>1</Sonuc><Sonuc_Str>OK</Sonuc_Str><DT_Bilgi><MO_3>2,50</MO_3></DT_Bilgi></TP_Ozel_Oran_SK_ListeResult></TP_Ozel_Oran_SK_ListeResponse></soap:Body></soap:Envelope>'),
                $this->xml($this->soapResult('TP_Ozel_Oran_Liste', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TP_Ozel_Oran_SK_Guncelle', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('KS_Kart_Ekle', ['Sonuc' => '1', 'KS_GUID' => 'KS-1', 'Sonuc_Str' => 'OK'])),
                $this->xml('<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><KS_Kart_ListeResponse><KS_Kart_ListeResult><Sonuc>1</Sonuc><Sonuc_Str>OK</Sonuc_Str><DT_Bilgi><KS_GUID>KS-1</KS_GUID><KK_No>4022********4026</KK_No><Kart_Adi>Test User</Kart_Adi></DT_Bilgi></KS_Kart_ListeResult></KS_Kart_ListeResponse></soap:Body></soap:Envelope>'),
                $this->xml($this->soapResult('KS_Kart_Sil', ['Sonuc' => '1', 'Sonuc_Str' => 'OK'])),
                $this->xml($this->soapResult('KS_Tahsilat', ['Sonuc' => '1', 'Islem_ID' => '77', 'UCD_URL' => 'NONSECURE', 'Sonuc_Str' => 'OK'])),
                $this->xml($this->soapResult('TP_Islem_Odeme', ['Sonuc' => '1', 'Islem_ID' => '12', 'Siparis_ID' => 'SIP-LEG'])),
                $this->xml($this->soapResult('Pos_Odeme', ['Sonuc' => '1', 'Islem_ID' => '13', 'Siparis_ID' => 'SIP-POS'])),
                $this->xml($this->soapResult('TP_Islem_Odeme_WNS', ['Sonuc' => '1', 'Islem_ID' => '14', 'Siparis_ID' => 'SIP-WNS'])),
                $this->xml($this->soapResult('TP_Islem_Sorgulama', ['Sonuc' => '1', 'Dekont_ID' => '99'])),
                $this->xml($this->soapResult('TP_Islem_Izleme', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TP_Islem_Dekont_Gonder', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TP_Islem_Iptal_Iade', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TP_Islem_Iptal_Iade_Kismi', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('ETS_Kontrol', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TO_Pre_Encrypting_OrtakOdeme', $token, false)),
                $this->xml($this->soapResult('TO_Tahsilat_Liste_OrtakOdeme', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('TO_Dekont_Islem', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_KartNo_Sifrele', 'ENC-CARD', false)),
                $this->xml($this->soapResult('Param_Talimat_Onizleme', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_Kaydet', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_Liste', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_Detay', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_Aktif_Yap', ['Sonuc' => '1'])),
                $this->xml($this->soapResult('Param_Talimat_Pasif_Yap', ['Sonuc' => '1'])),
            ]),
        ]);

        $customer = $gateway->createCustomer(new CreateCustomerRequest(customerNumber: 'CUST-1', name: 'Test User'));
        $this->assertTrue($customer->success);

        $bin = $gateway->queryBin('402277');
        $this->assertSame('1', (string) ($bin['Sonuc'] ?? ''));
        $this->assertStringContainsString('<BIN_SanalPos', (string) $this->history[0]['request']->getBody());
        $this->assertSame('https://test-dmz.param.com.tr/turkpos.ws/service_turkpos_test.asmx', (string) $this->history[0]['request']->getUri());

        $this->assertSame('1', (string) ($gateway->installmentRates()['Sonuc'] ?? ''));
        $installments = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 14990,
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
            installment: 3,
        ));
        $this->assertTrue($installments->success);
        $this->assertSame(15365, $installments->vftAmount);

        $this->assertSame('1', (string) ($gateway->companyRates()['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->updateSpecialRates('1014', ['MO_1' => '100', 'MO_12' => '-1'])['Sonuc'] ?? ''));
        $this->assertStringContainsString('<MO_12>-1</MO_12>', (string) $this->history[4]['request']->getBody());

        $stored = $gateway->tokenize(new TokenizeRequest(
            customerNumber: 'CUST-1',
            card: new Card('4022774022774026', '12', '2030', '000', 'Test User'),
        ));
        $this->assertSame('KS-1', $stored->panCode);
        $this->assertStringContainsString('<KS_Kart_Ekle', (string) $this->history[5]['request']->getBody());
        $this->assertSame('https://test-dmz.param.com.tr/out.ws/service_ks.asmx', (string) $this->history[5]['request']->getUri());

        $listed = $gateway->listCards(new ListCardsRequest(customerNumber: 'CUST-1'));
        $this->assertSame('KS-1', $listed->cards[0]->panCode);

        $deleted = $gateway->deleteCard(new DeleteCardRequest(customerNumber: 'CUST-1', panCode: 'KS-1'));
        $this->assertTrue($deleted->success);

        $paid = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-KS'),
            panCode: 'KS-1',
            customerNumber: 'CUST-1',
        ));
        $this->assertTrue($paid->success);
        $this->assertStringContainsString('<KS_Tahsilat', (string) $this->history[8]['request']->getBody());

        $card = new Card('4022774022774026', '12', '2030', '000', 'Test User');
        $this->assertTrue($gateway->payLegacy(new PaymentRequest(amount: 14990, card: $card, order: new Order('SIP-LEG')))->success);
        $this->assertStringContainsString('<TP_Islem_Odeme', (string) $this->history[9]['request']->getBody());
        $this->assertTrue($gateway->payPosOdeme(new PaymentRequest(amount: 14990, card: $card, order: new Order('SIP-POS')))->success);
        $this->assertStringContainsString('<Pos_Odeme', (string) $this->history[10]['request']->getBody());
        $this->assertTrue($gateway->payWns(new PaymentRequest(amount: 14990, card: $card, order: new Order('SIP-WNS')))->success);

        $this->assertSame('1', (string) ($gateway->queryByReceipt('99')['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->transactionHistory('12.12.2020 00:00:00', '12.12.2020 23:59:59')['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->sendReceipt('99', 'ops@example.com')['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->cancelByReceipt('99')['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->refundByReceipt('99', 1000)['Sonuc'] ?? ''));
        $this->assertStringContainsString('<Tutar>10.00</Tutar>', (string) $this->history[16]['request']->getBody());

        $this->assertSame('1', (string) ($gateway->etsKontrol('11111111111')['Sonuc'] ?? ''));
        $this->assertStringContainsString('ServiceSecuritySoapHeader', (string) $this->history[17]['request']->getBody());

        $shared = $gateway->createSharedPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-ORTAK'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
        $this->assertSame($token, $shared->fields['s']);
        $this->assertStringContainsString('<Borclu_Tutar>e|149,90</Borclu_Tutar>', (string) $this->history[18]['request']->getBody());

        $this->assertSame('1', (string) ($gateway->sharedPaymentList('20.12.2020', '21.12.2020')['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->sendHostReceipt('99', 'ops@example.com')['Sonuc'] ?? ''));

        $encrypted = $gateway->encryptInstructionCard('4022774022774026', 'M-UID-1');
        $this->assertSame('ENC-CARD', $encrypted['Result'] ?? null);
        $this->assertSame('https://test-dmz.param.com.tr/param.ws/service_talimat.asmx', (string) $this->history[21]['request']->getUri());

        $talimat = ['Veri' => 'TOKEN', 'M_UID' => 'M-UID-1', 'T_ID' => '1000400', 'P' => '3'];
        $this->assertSame('1', (string) ($gateway->instructionPreview($talimat + ['KK_No' => '4022774022774026', 'Tutar' => '11,51'])['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->instructionSave($talimat + ['KK_Sahibi' => 'Test User'])['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->instructionList($talimat)['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->instructionDetail($talimat)['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->instructionActivate($talimat)['Sonuc'] ?? ''));
        $this->assertSame('1', (string) ($gateway->instructionDeactivate($talimat)['Sonuc'] ?? ''));
        $this->assertStringContainsString('<S>', (string) $this->history[22]['request']->getBody());
        $this->assertStringContainsString('<M_UID>M-UID-1</M_UID>', (string) $this->history[22]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '10738',
            'username' => 'Test',
            'password' => 'Test',
            'guid' => 'GUID-SECRET',
            'terminal_id' => '10738',
            'test_mode' => true,
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function threeDPayload(): array
    {
        $hash = (new ParamHash())->threeD('ISLEM-1', 'MD-VALUE', '1', 'SIP-10045', 'GUID-SECRET');

        return [
            'islemGUID' => 'ISLEM-1',
            'md' => 'MD-VALUE',
            'mdStatus' => '1',
            'orderId' => 'SIP-10045',
            'islemHash' => $hash,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function hostPayload(): array
    {
        $hash = (new ParamHash())->callback('10738', 'GUID-SECRET', '99', '149,90', 'SIP-10045', '10');

        return [
            'TURKPOS_RETVAL_Sonuc' => '1',
            'TURKPOS_RETVAL_GUID' => 'GUID-SECRET',
            'TURKPOS_RETVAL_Dekont_ID' => '99',
            'TURKPOS_RETVAL_Tahsilat_Tutari' => '149,90',
            'TURKPOS_RETVAL_Siparis_ID' => 'SIP-10045',
            'TURKPOS_RETVAL_Islem_ID' => '10',
            'TURKPOS_RETVAL_Hash' => $hash,
        ];
    }

    /**
     * @param array<string, string>|string $result
     */
    private function soapResult(string $operation, array|string $result, bool $wrap = true): string
    {
        if (!$wrap) {
            return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><' . $operation . 'Response><' . $operation . 'Result>' . htmlspecialchars((string) $result, ENT_XML1) . '</' . $operation . 'Result></' . $operation . 'Response></soap:Body></soap:Envelope>';
        }
        $inner = '';
        foreach ($result as $key => $value) {
            $inner .= '<' . $key . '>' . htmlspecialchars((string) $value, ENT_XML1) . '</' . $key . '>';
        }

        return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><' . $operation . 'Response><' . $operation . 'Result>' . $inner . '</' . $operation . 'Result></' . $operation . 'Response></soap:Body></soap:Envelope>';
    }

    private function queryXml(): string
    {
        return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><TP_Islem_Sorgulama4Response><TP_Islem_Sorgulama4Result><Sonuc>1</Sonuc><Sonuc_Str>OK</Sonuc_Str><DT_Bilgi><Siparis_ID>SIP-10045</Siparis_ID><Bank_Trans_ID>TX-1</Bank_Trans_ID><Bank_AuthCode>123456</Bank_AuthCode><Toplam_Tutar>149.90</Toplam_Tutar><Durum>SUCCESS</Durum></DT_Bilgi></TP_Islem_Sorgulama4Result></TP_Islem_Sorgulama4Response></soap:Body></soap:Envelope>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(ParamGateway $gateway): array
    {
        $property = new \ReflectionProperty(ParamGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }

    /**
     * @param list<Response|callable> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack]);
    }
}
