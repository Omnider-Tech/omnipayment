<?php

declare(strict_types=1);

namespace OmniPayment\Tests\PayFlex;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\GatewayException;
use OmniPayment\Gateways\IsbankPayflex\IsbankPayflexGateway;
use OmniPayment\Gateways\PayFlex\PayFlexGateway;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Gateways\ZiraatPayflex\ZiraatPayflexGateway;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\InstallmentQueryRequest;
use OmniPayment\Models\Request\PaymentRequest;
use OmniPayment\Models\Request\QueryRequest;
use OmniPayment\Models\Request\RecurringQueryRequest;
use OmniPayment\Models\Request\ThreeDFormRequest;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayFlexBanksTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    /**
     * @return array<string, array{0: class-string<PayFlexGateway>, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string}>
     */
    public static function banks(): array
    {
        return [
            'vakifbank' => [
                VakifbankPayflexGateway::class,
                'vakifbank',
                'https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx',
                'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
                'https://onlineodemetest.vakifbank.com.tr:4443/UIService/Search.aspx',
                'https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx',
                'https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
                'https://onlineodeme.vakifbank.com.tr:4443/UIService/Search.aspx',
            ],
            'ziraat_payflex' => [
                ZiraatPayflexGateway::class,
                'ziraat_payflex',
                'https://preprod.payflex.com.tr/ZiraatBank/MpiWeb/Enrollment.aspx',
                'https://preprod.payflex.com.tr/Ziraatbank/VposWeb/v3/Vposreq.aspx',
                'https://preprod.payflex.com.tr/ZIRAATBANK/UIWebService/Search.aspx',
                'https://mpi.ziraatbank.com.tr/Enrollment.aspx',
                'https://sanalpos.ziraatbank.com.tr/v4/v3/Vposreq.aspx',
                'https://sanalpos.ziraatbank.com.tr/v4/UIWebService/Search.aspx',
            ],
            'isbank_payflex' => [
                IsbankPayflexGateway::class,
                'isbank_payflex',
                'https://sanalpos.innova.com.tr/ISBANK/MpiWeb/Enrollment.aspx',
                'https://sanalpos.innova.com.tr/ISBANK/VposWeb/v3/Vposreq.aspx',
                'https://sanalpos.innova.com.tr/ISBANK/UIWebService/Search.aspx',
                'https://mpi.vpos.isbank.com.tr/Enrollment.aspx',
                'https://trx.vpos.isbank.com.tr/v3/Vposreq.aspx',
                'https://trx.vpos.isbank.com.tr/UIWebService/Search.aspx',
            ],
        ];
    }

    /**
     * @param class-string<PayFlexGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankUsesSharedPayFlexClass(
        string $class,
        string $name,
        string $testEnrollment,
        string $testVpos,
        string $testSearch,
        string $liveEnrollment,
        string $liveVpos,
        string $liveSearch,
    ): void {
        $testGateway = new $class($this->config());
        $liveGateway = new $class($this->config(['test_mode' => false]));

        $this->assertInstanceOf(PayFlexGateway::class, $testGateway);
        $this->assertSame($name, $testGateway->name());
        $this->assertSame($testEnrollment, $this->endpointsOf($testGateway)['enrollment']);
        $this->assertSame($testVpos, $this->endpointsOf($testGateway)['vpos']);
        $this->assertSame($testSearch, $this->endpointsOf($testGateway)['search']);
        $this->assertSame($liveEnrollment, $this->endpointsOf($liveGateway)['enrollment']);
        $this->assertSame($liveVpos, $this->endpointsOf($liveGateway)['vpos']);
        $this->assertSame($liveSearch, $this->endpointsOf($liveGateway)['search']);
        $this->assertSame($name, PaymentClient::make($name, $this->config())->gateway()->name());
    }

    public function testFactoryHelpers(): void
    {
        $this->assertSame('vakifbank', PaymentClient::vakifbank($this->config())->gateway()->name());
        $this->assertSame('ziraat_payflex', PaymentClient::ziraatPayflex($this->config())->gateway()->name());
        $this->assertSame('isbank_payflex', PaymentClient::isbankPayflex($this->config())->gateway()->name());
        $this->assertSame('ziraat_nestpay', PaymentClient::ziraatNestpay([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ])->gateway()->name());
        $this->assertSame('isbank_nestpay', PaymentClient::isbankNestpay([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ])->gateway()->name());
    }

    /**
     * @param class-string<PayFlexGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankNonSecureSaleUsesBankVpos(
        string $class,
        string $name,
        string $testEnrollment,
        string $testVpos,
        string $testSearch,
        string $liveEnrollment,
        string $liveVpos,
        string $liveSearch,
    ): void {
        $gateway = new $class($this->config(['allow_non_secure' => true]), [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->vposXml('Sale', 'tx-sale-1')),
            ]),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1050,
            currency: 'TRY',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-sale-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame($name, $gateway->name());
        $this->assertSame($testVpos, (string) $this->history[0]['request']->getUri());
        $this->assertNotSame('', $testEnrollment);
        $this->assertNotSame('', $testSearch);
        $this->assertNotSame('', $liveEnrollment);
        $this->assertNotSame('', $liveVpos);
        $this->assertNotSame('', $liveSearch);
    }

    public function testZiraatThreeDFormPostsEnrollment(): void
    {
        $gateway = new ZiraatPayflexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->enrollmentXml()),
            ]),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            successUrl: 'https://www.store.com/success',
            failureUrl: 'https://www.store.com/fail',
            order: new Order('SIP-1'),
            clientIp: '1.1.1.1',
            verifyEnrollmentRequestId: 'enroll-1',
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame(
            'https://preprod.payflex.com.tr/ZiraatBank/MpiWeb/Enrollment.aspx',
            (string) $this->history[0]['request']->getUri(),
        );
        $this->assertStringContainsString('MerchantId=000100000013506', (string) $this->history[0]['request']->getBody());
    }

    public function testIsbankQueryUsesBankSearch(): void
    {
        $gateway = new IsbankPayflexGateway($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->searchXml()),
            ]),
        ]);

        $response = $gateway->query(new QueryRequest(transactionId: 'tx-sale-1'));

        $this->assertTrue($response->success);
        $this->assertSame(
            'https://sanalpos.innova.com.tr/ISBANK/UIWebService/Search.aspx',
            (string) $this->history[0]['request']->getUri(),
        );
    }

    public function testZiraatRecurringQueryIsUnsupported(): void
    {
        $gateway = new ZiraatPayflexGateway($this->config());

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('PayFlex [ziraat_payflex] does not support [queryRecurring].');
        $gateway->queryRecurring(new RecurringQueryRequest(batchOrderId: 'order-1001'));
    }

    public function testZiraatClientRejectsCardStorage(): void
    {
        $client = PaymentClient::ziraatPayflex($this->config());

        $this->assertFalse($client->gateway() instanceof \OmniPayment\Contracts\SupportsTokenization);
        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway [ziraat_payflex] does not support [OmniPayment\\Contracts\\SupportsTokenization].');
        $client->createCustomer(new CreateCustomerRequest('1001', 'Test User'));
    }

    public function testIsbankClientRejectsInstallmentQuery(): void
    {
        $client = PaymentClient::isbankPayflex($this->config());

        $this->assertFalse($client->gateway() instanceof \OmniPayment\Contracts\SupportsInstallmentQuery);
        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Gateway [isbank_payflex] does not support [OmniPayment\\Contracts\\SupportsInstallmentQuery].');
        $client->queryInstallments(new InstallmentQueryRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            installment: 3,
        ));
    }

    public function testEndpointOverride(): void
    {
        $gateway = new ZiraatPayflexGateway($this->config([
            'enrollment_url' => 'https://mpi.example.test/Enrollment.aspx',
            'vpos_url' => 'https://vpos.example.test/Vposreq.aspx',
            'search_url' => 'https://search.example.test/Search.aspx',
        ]));

        $this->assertSame('https://mpi.example.test/Enrollment.aspx', $this->endpointsOf($gateway)['enrollment']);
        $this->assertSame('https://vpos.example.test/Vposreq.aspx', $this->endpointsOf($gateway)['vpos']);
        $this->assertSame('https://search.example.test/Search.aspx', $this->endpointsOf($gateway)['search']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '000100000013506',
            'password' => '123456',
            'terminal_no' => 'VP000579',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(PayFlexGateway $gateway): array
    {
        $property = new \ReflectionProperty(\OmniPayment\Gateways\PayFlex\PayFlexBase::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }

    /**
     * @param list<Response> $responses
     */
    private function guzzle(array $responses): GuzzleClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GuzzleClient(['handler' => $stack]);
    }

    private function vposXml(string $type, string $transactionId): string
    {
        return <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>{$type}</TransactionType>
  <TransactionId>{$transactionId}</TransactionId>
  <OrderId>order-1001</OrderId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <AuthCode>11234</AuthCode>
  <HostDate>201101240006</HostDate>
  <Rrn>201101240006</Rrn>
  <CurrencyAmount>10.50</CurrencyAmount>
  <CurrencyCode>949</CurrencyCode>
  <TerminalNo>VP000579</TerminalNo>
</VposResponse>
XML;
    }

    private function enrollmentXml(): string
    {
        return <<<XML
<IPaySecure>
  <Message ID="enroll-1">
    <VERes>
      <Version>1.0.2</Version>
      <Status>Y</Status>
      <PaReq>pareq-token</PaReq>
      <ACSUrl>https://acs.example/start</ACSUrl>
      <TermUrl>https://mpi.example/pares</TermUrl>
      <MD>md-token</MD>
      <ACTUALBRAND>200</ACTUALBRAND>
    </VERes>
  </Message>
  <VerifyEnrollmentRequestId>enroll-1</VerifyEnrollmentRequestId>
</IPaySecure>
XML;
    }

    private function searchXml(): string
    {
        return <<<XML
<SearchResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
    <ResponseDateTime>2020-05-06T11:29:32.52</ResponseDateTime>
    <IsIdempotent>false</IsIdempotent>
  </ResponseInfo>
  <TransactionSearchResultInfo>
    <TransactionSearchResultInfo>
      <TransactionId>tx-sale-1</TransactionId>
      <OrderId>order-1001</OrderId>
      <TransactionType>Sale</TransactionType>
      <Amount>10.50</Amount>
      <ResultCode>0000</ResultCode>
    </TransactionSearchResultInfo>
  </TransactionSearchResultInfo>
</SearchResponse>
XML;
    }
}
