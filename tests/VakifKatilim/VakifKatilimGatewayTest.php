<?php

declare(strict_types=1);

namespace OmniPayment\Tests\VakifKatilim;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifKatilim\VakifKatilimGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Models\Request\CancelRequest;
use OmniPayment\Models\Request\CaptureRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\Models\Request\PaymentFormVerifyRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\PreAuthRequest;
use OmniPayment\Models\Request\QueryDetailedRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RefundRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\VerifyRequest;
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\VakifKatilimHash;
use PHPUnit\Framework\TestCase;

final class VakifKatilimGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testConstructorRequiresCredentials(): void
    {
        $this->expectException(GatewayException::class);
        new VakifKatilimGateway(['merchant_id' => '100']);
    }

    public function testEndpointsUseCommonPaymentPage(): void
    {
        $gateway = new VakifKatilimGateway($this->config());
        $endpoints = $this->endpointsOf($gateway);

        $this->assertSame('vakif_katilim', $gateway->name());
        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage', $endpoints['payment']);
        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home', $endpoints['api']);
    }

    public function testPaymentClientFactoryUsesVakifKatilim(): void
    {
        $this->assertSame('vakif_katilim', PaymentClient::make('vakif_katilim', $this->config())->gateway()->name());
        $this->assertSame('vakif_katilim', PaymentClient::vakifKatilim($this->config())->gateway()->name());
    }

    public function testCreatePaymentFormDoesNotIncludeCardOrPlainPassword(): void
    {
        $form = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame('https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage', $form->action);
        $this->assertSame('SIP-10045', $form->fields['MerchantOrderId']);
        $this->assertSame('14990', $form->fields['Amount']);
        $this->assertSame('0949', $form->fields['FECCurrencyCode']);
        $this->assertArrayNotHasKey('CardNumber', $form->fields);
        $this->assertArrayNotHasKey('password', $form->fields);
        $this->assertSame((new VakifKatilimHash())->hashedPassword('api-pass'), $form->fields['HashPassword']);
        $this->assertSame('3', $form->fields['TransactionSecurity']);
        $this->assertSame(
            (new VakifKatilimHash())->generateRequest(
                '100',
                'SIP-10045',
                '14990',
                'https://www.store.com/success',
                'https://www.store.com/fail',
                'apiuser',
                'api-pass',
            ),
            $form->fields['HashData'],
        );
        $this->assertStringNotContainsString('api-pass', $form->html);
    }

    public function testCreateThreeDFormPostsXmlAndReturnsBankHtml(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/html'], '<html><form>3d</form></html>'),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertStringContainsString('<form>3d</form>', $form->html);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<MerchantOrderId>SIP-10045</MerchantOrderId>', $body);
        $this->assertStringContainsString('<Amount>14990</Amount>', $body);
        $this->assertStringContainsString('<DisplayAmount>149.90</DisplayAmount>', $body);
        $this->assertStringContainsString('<CurrencyCode>0949</CurrencyCode>', $body);
        $this->assertStringContainsString('<CardNumber>5188961939192544</CardNumber>', $body);
        $this->assertStringContainsString('<CardExpireDateYear>25</CardExpireDateYear>', $body);
        $this->assertStringContainsString('<TransactionSecurity>3</TransactionSecurity>', $body);
        $this->assertStringNotContainsString('api-pass', $body);
        $this->assertSame(
            'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/ThreeDModelPayGate',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testVerifyAcceptsSignedThreeDCallback(): void
    {
        $response = (new VakifKatilimGateway($this->config()))->verify(new VerifyRequest(
            payload: $this->signedCallback(['MD' => 'MD-VALUE', 'ProvisionNumber' => '']),
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame('authenticated', $response->status);
        $this->assertSame('MD-VALUE', $response->mpiTransactionId);
    }

    public function testVerifyRejectsInvalidThreeDHash(): void
    {
        $payload = $this->signedCallback(['MD' => 'MD-VALUE']);
        $payload['HashData'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new VakifKatilimGateway($this->config()))->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testPayCompletesProvisionWithMd(): void
    {
        $gateway = new VakifKatilimGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ]), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            mpiTransactionId: 'MD-VALUE',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('P12345', $response->authCode);
        $this->assertStringContainsString('<Data>MD-VALUE</Data>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('ThreeDModelProvisionGate', (string) $this->history[0]['request']->getUri());
    }

    public function testPayWithCardReturnsPendingThreeDHtml(): void
    {
        $gateway = new VakifKatilimGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ]), [
            'guzzle' => $this->guzzle([
                new Response(200, ['Content-Type' => 'text/html'], '<html><form>3d</form></html>'),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertStringContainsString('<form>3d</form>', (string) ($response->raw['html'] ?? ''));
    }

    public function testCreatePaymentFormMapsUsdTlAndRub(): void
    {
        $usd = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-USD'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'USD',
        ));
        $tl = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-TL'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'TL',
        ));
        $rub = (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-RUB'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'RUB',
        ));

        $this->assertSame('0840', $usd->fields['FECCurrencyCode']);
        $this->assertSame('0949', $tl->fields['FECCurrencyCode']);
        $this->assertSame('0810', $rub->fields['FECCurrencyCode']);
    }

    public function testCreatePaymentFormRejectsUnsupportedCurrency(): void
    {
        $this->expectException(GatewayException::class);
        (new VakifKatilimGateway($this->config()))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-CHF'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
            currency: 'CHF',
        ));
    }

    public function testPayReturnsPendingForm(): void
    {
        $response = (new VakifKatilimGateway($this->config([
            'success_url' => 'https://www.store.com/success',
            'error_url' => 'https://www.store.com/fail',
        ])))->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Pending, $response->status);
        $this->assertSame('149.90', $response->raw['amount'] ?? null);
    }

    public function testPayRequiresReturnUrls(): void
    {
        $this->expectException(PaymentException::class);
        (new VakifKatilimGateway($this->config()))->pay(new PaymentRequest(
            amount: 1000,
            order: new Order('SIP-1'),
        ));
    }

    public function testVerifyPaymentFormConfirmsApprovedCallbackWithQuery(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $response = $gateway->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback(),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertStringContainsString('<MerchantOrderId>SIP-10045</MerchantOrderId>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('SelectOrderByMerchantOrderId', (string) $this->history[0]['request']->getUri());
    }

    public function testVerifyPaymentFormRejectsInvalidHash(): void
    {
        $payload = $this->signedCallback();
        $payload['HashData'] = 'invalid';

        $this->expectException(VerificationException::class);
        (new VakifKatilimGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $payload,
            orderId: 'SIP-10045',
            amount: 14990,
        ));
    }

    public function testVerifyPaymentFormReturnsFailedForDeclinedCallback(): void
    {
        $response = (new VakifKatilimGateway($this->config()))->verifyPaymentForm(new PaymentFormVerifyRequest(
            payload: $this->signedCallback([
                'ResponseCode' => '05',
                'ResponseMessage' => 'Declined',
            ]),
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertFalse($response->success);
        $this->assertSame(TransactionStatus::Failed, $response->status);
    }

    public function testQueryReadsPaidSale(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($query->success);
        $this->assertSame('paid', $query->status);
        $this->assertSame(14990, $query->transactions[0]['amount'] ?? null);
    }

    public function testQueryConvertsDecimalFirstAmountToMinorUnits(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml(str_replace('<FirstAmount>149.90</FirstAmount>', '<FirstAmount>9.30</FirstAmount>', $this->queryXml())),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            orderId: 'SIP-10045',
            amount: 930,
        ));

        $this->assertTrue($query->success);
        $this->assertSame(930, $query->transactions[0]['amount'] ?? null);
    }

    public function testPreAuthPostsCardToPreAuthorizaten(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->preAuth(new PreAuthRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            order: new Order('SIP-10046'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Authorized, $response->status);
        $this->assertStringContainsString('PreAuthorizaten', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<TransactionSecurity>5</TransactionSecurity>', (string) $this->history[0]['request']->getBody());
        $this->assertStringNotContainsString('api-pass', (string) $this->history[0]['request']->getBody());
    }

    public function testCaptureQueriesThenPostsPreAuthorizationClose(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml(['LastOrderStatus' => '2'])),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 14990,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Captured, $response->status);
        $this->assertStringContainsString('PreAuthorizationClose', (string) $this->history[1]['request']->getUri());
    }

    public function testCancelQueriesThenPostsSaleReversal(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('SaleReversal', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('<OrderId>11830395</OrderId>', (string) $this->history[1]['request']->getBody());
    }

    public function testRefundWithoutAmountUsesQueryAmount(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('DrawBack', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('<Amount>14990</Amount>', (string) $this->history[1]['request']->getBody());
    }

    public function testTokenizePostsCardSaveAndReturnsCardGuid(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml('<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><CardGuid>429675215AD44D38B05793911EAE1F9D</CardGuid></VPosTransactionResponseContract>'),
            ]),
        ]);

        $response = $gateway->tokenize(new TokenizeRequest(
            '200',
            new Card('5353550000951234', '01', '2023', '123', 'Hasan Karacan'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame('429675215AD44D38B05793911EAE1F9D', $response->panCode);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('CardSave', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<VPosCardDataContract>', $body);
        $this->assertStringContainsString('<CardNumber>5353550000951234</CardNumber>', $body);
        $this->assertStringContainsString('<CardExpireDateYear>23</CardExpireDateYear>', $body);
        $this->assertStringNotContainsString('api-pass', $body);
        $this->assertArrayNotHasKey('CardCVV2', $response->raw);
    }

    public function testTokenizeRequiresHolderName(): void
    {
        $this->expectException(TokenizationException::class);
        (new VakifKatilimGateway($this->config()))->tokenize(new TokenizeRequest(
            '200',
            new Card('5353550000951234', '01', '2023', '123'),
        ));
    }

    public function testListCardsReadsMaskedStoredCards(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml('<VPosTransactionResponseContract><VPosCardData><VposCardInfoContract><VposCardInfoContract><CardGuid>AAB4BBC307654E6CB4BEB3BB89ADDB61</CardGuid><CardNumber>5406********6038</CardNumber><CardHolderName>Hasan Karacan</CardHolderName></VposCardInfoContract></VposCardInfoContract></VPosCardData><ResponseCode>00</ResponseCode></VPosTransactionResponseContract>'),
            ]),
        ]);

        $response = $gateway->listCards(new ListCardsRequest('200'));

        $this->assertTrue($response->success);
        $this->assertCount(1, $response->cards);
        $this->assertSame('AAB4BBC307654E6CB4BEB3BB89ADDB61', $response->cards[0]->panCode);
        $this->assertSame('5406********6038', $response->cards[0]->panMasked);
        $this->assertStringContainsString('CardSelectAll', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<VPosCardDataContract>', (string) $this->history[0]['request']->getBody());
    }

    public function testListCardsWithPanCodeUsesCardSelect(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml('<VPosTransactionResponseContract><VPosCardData><VposCardInfoContract><CardGuid>AAB4BBC307654E6CB4BEB3BB89ADDB61</CardGuid><CardNumber>5406********6038</CardNumber></VposCardInfoContract></VPosCardData><ResponseCode>00</ResponseCode></VPosTransactionResponseContract>'),
            ]),
        ]);

        $response = $gateway->listCards(new ListCardsRequest('200', 'AAB4BBC307654E6CB4BEB3BB89ADDB61'));

        $this->assertTrue($response->success);
        $this->assertSame('AAB4BBC307654E6CB4BEB3BB89ADDB61', $response->cards[0]->panCode ?? null);
        $this->assertSame(
            'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home/CardSelect',
            (string) $this->history[0]['request']->getUri(),
        );
        $this->assertStringContainsString('<CardGuid>AAB4BBC307654E6CB4BEB3BB89ADDB61</CardGuid>', (string) $this->history[0]['request']->getBody());
    }

    public function testDeleteCardPostsCardDelete(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml('<VPosTransactionResponseContract><ResponseCode>00</ResponseCode></VPosTransactionResponseContract>'),
            ]),
        ]);

        $response = $gateway->deleteCard(new DeleteCardRequest('200', 'A3193146D00E443985B2666A6C9754E2'));

        $this->assertTrue($response->success);
        $this->assertSame('A3193146D00E443985B2666A6C9754E2', $response->panCode);
        $this->assertStringContainsString('CardDelete', (string) $this->history[0]['request']->getUri());
    }

    public function testPayWithStoredCardPostsMailOrderSale(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            order: new Order('SIP-10047'),
            panCode: '429675215AD44D38B05793911EAE1F9D',
            customerNumber: '200',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('MailOrderSale', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<CardGuid>429675215AD44D38B05793911EAE1F9D</CardGuid>', $body);
        $this->assertStringContainsString('<TransactionSecurity>1</TransactionSecurity>', $body);
        $this->assertStringNotContainsString('<CardNumber>', $body);
    }

    public function testPayWithCardAndAllowNonSecurePostsNon3DPayGate(): void
    {
        $gateway = new VakifKatilimGateway($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('Non3DPayGate', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<TransactionSecurity>5</TransactionSecurity>', $body);
        $this->assertStringContainsString('<CardNumber>5188961939192544</CardNumber>', $body);
        $this->assertStringNotContainsString('api-pass', $body);
    }

    public function testPayWithCardAndMailOrderPostsOpenCardMailOrderSale(): void
    {
        $gateway = new VakifKatilimGateway($this->config(['mail_order' => true]), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('5188961939192544', '06', '2025', '929', 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('MailOrderSale', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<TransactionSecurity>1</TransactionSecurity>', $body);
        $this->assertStringContainsString('<CardNumber>5188961939192544</CardNumber>', $body);
        $this->assertStringContainsString('<CardCVV2>929</CardCVV2>', $body);
    }

    public function testPayWithMaskedInsuranceCardPostsIdentityTaxNumber(): void
    {
        $gateway = new VakifKatilimGateway($this->config(['identity_tax_number' => '10070186788']), [
            'guzzle' => $this->guzzle([
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 14990,
            card: new Card('123456*7890', '06', '2025', null, 'Test User'),
            order: new Order('SIP-10045'),
        ));

        $this->assertTrue($response->success);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('MailOrderSale', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<CardNumber>123456*7890</CardNumber>', $body);
        $this->assertStringContainsString('<IdentityTaxNumber>10070186788</IdentityTaxNumber>', $body);
        $this->assertStringNotContainsString('<CardCVV2>', $body);
    }

    public function testQueryByDateRangePostsSelectOrderAndReadsMultipleContracts(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->selectOrderXml()),
            ]),
        ]);

        $query = $gateway->query(new QueryRequest(
            startDate: '2020-12-01',
            endDate: '2020-12-25',
            amount: 270,
            authCode: '831168',
        ));

        $this->assertTrue($query->success);
        $this->assertCount(2, $query->transactions);
        $this->assertSame('709834990', $query->transactions[0]['orderId'] ?? null);
        $this->assertSame(390, $query->transactions[0]['amount'] ?? null);
        $this->assertSame('424636131', $query->transactions[1]['orderId'] ?? null);
        $this->assertSame(270, $query->transactions[1]['amount'] ?? null);
        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('SelectOrder', (string) $this->history[0]['request']->getUri());
        $this->assertStringNotContainsString('SelectOrderByMerchantOrderId', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('<StartDate>2020-12-01</StartDate>', $body);
        $this->assertStringContainsString('<EndDate>2020-12-25</EndDate>', $body);
        $this->assertStringContainsString('<LowerLimit>2.70</LowerLimit>', $body);
        $this->assertStringContainsString('<UpperLimit>2.70</UpperLimit>', $body);
        $this->assertStringContainsString('<ProvNumber>831168</ProvNumber>', $body);
    }

    public function testQueryDetailedPostsSelectOrderByMerchantOrderId(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml(
                    '<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><VPosOrderData>'
                    . '<OrderContract><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>11830395</OrderId><LastOrderStatus>1</LastOrderStatus><FirstAmount>149.90</FirstAmount><ResponseCode>00</ResponseCode><Stan>458943</Stan></OrderContract>'
                    . '<OrderContract><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>11830396</OrderId><LastOrderStatus>5</LastOrderStatus><FirstAmount>10.00</FirstAmount><DrawbackAmount>10.00</DrawbackAmount><ResponseCode>00</ResponseCode><Stan>458944</Stan><OrderDate>2026-12-25</OrderDate></OrderContract>'
                    . '</VPosOrderData></VPosTransactionResponseContract>'
                ),
            ]),
        ]);

        $detail = $gateway->queryDetailed(new QueryDetailedRequest('SIP-10045'));
        $this->assertTrue($detail->success);
        $this->assertSame('refunded', $detail->status);
        $this->assertSame(14990, $detail->transactionAmount);
        $this->assertSame(1000, $detail->refundTransactionAmount);
        $this->assertSame(13990, $detail->netTransactionAmount);
        $this->assertSame('458944', $detail->refunds[0]['referenceNumber']);
        $uri = (string) $this->history[0]['request']->getUri();
        $this->assertStringContainsString('/SelectOrder', $uri);
        $this->assertStringNotContainsString('SelectOrderByMerchantOrderId', $uri);
        $this->assertStringContainsString('<MerchantOrderId>SIP-10045</MerchantOrderId>', (string) $this->history[0]['request']->getBody());
    }

    public function testQueryByDateRangeRejectsMoreThanNinetyDays(): void
    {
        $this->expectException(\OmniPayment\Exceptions\QueryException::class);
        (new VakifKatilimGateway($this->config()))->query(new QueryRequest(
            startDate: '2020-01-01',
            endDate: '2020-04-15',
        ));
    }

    public function testPartialCapturePostsPreAuthorizationPartialClose(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml(['LastOrderStatus' => '2'])),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'SIP-10045',
            amount: 5000,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Captured, $response->status);
        $this->assertStringContainsString('PreAuthorizationPartialClose', (string) $this->history[1]['request']->getUri());
        $this->assertStringContainsString('<Amount>5000</Amount>', (string) $this->history[1]['request']->getBody());
        $this->assertStringContainsString('<DisplayAmount>50.00</DisplayAmount>', (string) $this->history[1]['request']->getBody());
    }

    public function testCancelAuthorizedPreAuthPostsPreAuthorizationReversal(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml(['LastOrderStatus' => '2'])),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Cancelled, $response->status);
        $this->assertStringContainsString('PreAuthorizationReversal', (string) $this->history[1]['request']->getUri());
    }

    public function testRefundAuthorizedPreAuthPostsPreAuthorizationDrawBack(): void
    {
        $gateway = new VakifKatilimGateway($this->config(), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml(['LastOrderStatus' => '2'])),
                $this->xml($this->approvedXml()),
            ]),
        ]);

        $response = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'SIP-10045',
            orderId: 'SIP-10045',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Refunded, $response->status);
        $this->assertStringContainsString('PreAuthorizationDrawBack', (string) $this->history[1]['request']->getUri());
    }

    public function testInvoicePaymentTypeIsSentOnFormAndCancel(): void
    {
        $form = (new VakifKatilimGateway($this->config(['payment_type' => '2'])))->createPaymentForm(new PaymentFormRequest(
            amount: 14990,
            order: new Order('SIP-10045'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));
        $this->assertSame('2', $form->fields['PaymentType']);

        $gateway = new VakifKatilimGateway($this->config(['payment_type' => '2']), [
            'guzzle' => $this->guzzle([
                $this->xml($this->queryXml()),
                $this->xml($this->approvedXml()),
            ]),
        ]);
        $response = $gateway->cancel(new CancelRequest(referenceTransactionId: 'SIP-10045'));

        $this->assertTrue($response->success);
        $this->assertStringContainsString('<PaymentType>3</PaymentType>', (string) $this->history[1]['request']->getBody());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '100',
            'customer_id' => '200',
            'username' => 'apiuser',
            'password' => 'api-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function signedCallback(array $overrides = []): array
    {
        $payload = $overrides + [
            'ResponseCode' => '00',
            'ResponseMessage' => 'Islem basarili',
            'MerchantOrderId' => 'SIP-10045',
            'OrderId' => '11830395',
            'ProvisionNumber' => 'P12345',
            'RRN' => '123456789012',
            'Stan' => '458943',
        ];
        $payload['HashData'] = (new VakifKatilimHash())->generateCallback(
            $payload['MerchantOrderId'],
            $payload['ResponseCode'],
            $payload['OrderId'],
            'api-pass',
        );

        return $payload;
    }

    /**
     * @param array<string, string> $overrides
     */
    private function queryXml(array $overrides = []): string
    {
        $fields = $overrides + [
            'MerchantOrderId' => 'SIP-10045',
            'OrderId' => '11830395',
            'FirstAmount' => '149.90',
            'LastOrderStatus' => '1',
            'ResponseCode' => '00',
            'ProvNumber' => 'P12345',
            'RRN' => '123456789012',
            'Stan' => '458943',
        ];

        $contract = '';
        foreach ($fields as $name => $value) {
            $contract .= '<' . $name . '>' . $value . '</' . $name . '>';
        }

        return '<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><VPosOrderData><OrderContract>' . $contract . '</OrderContract></VPosOrderData></VPosTransactionResponseContract>';
    }

    private function selectOrderXml(): string
    {
        return '<VPosTransactionResponseContract><VPosOrderData>'
            . '<OrderContract><OrderId>12754</OrderId><MerchantOrderId>709834990</MerchantOrderId><LastOrderStatus>1</LastOrderStatus><TransactionStatus>2</TransactionStatus><FirstAmount>3.90</FirstAmount><ResponseCode>05</ResponseCode></OrderContract>'
            . '<OrderContract><OrderId>12753</OrderId><MerchantOrderId>424636131</MerchantOrderId><LastOrderStatus>1</LastOrderStatus><TransactionStatus>1</TransactionStatus><FirstAmount>2.70</FirstAmount><ProvNumber>831168</ProvNumber><ResponseCode>00</ResponseCode></OrderContract>'
            . '</VPosOrderData><ResponseCode>00</ResponseCode></VPosTransactionResponseContract>';
    }

    private function approvedXml(): string
    {
        return '<VPosTransactionResponseContract><ResponseCode>00</ResponseCode><ResponseMessage>OK</ResponseMessage><MerchantOrderId>SIP-10045</MerchantOrderId><OrderId>11830395</OrderId><ProvisionNumber>P12345</ProvisionNumber><RRN>123456789012</RRN><Stan>458943</Stan><VPosMessage><MerchantOrderId>SIP-10045</MerchantOrderId></VPosMessage></VPosTransactionResponseContract>';
    }

    private function xml(string $body): Response
    {
        return new Response(200, ['Content-Type' => 'text/xml'], $body);
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(VakifKatilimGateway $gateway): array
    {
        $property = new \ReflectionProperty(VakifKatilimGateway::class, 'endpoints');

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
