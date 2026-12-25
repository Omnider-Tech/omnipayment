<?php

declare(strict_types=1);

namespace OmniPayment\Tests\VakifbankPayflex;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use OmniPayment\Exceptions\AgricultureException;
use OmniPayment\Exceptions\CampaignException;
use OmniPayment\Exceptions\CancelException;
use OmniPayment\Exceptions\CaptureException;
use OmniPayment\Exceptions\CardVerificationException;
use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Exceptions\PointException;
use OmniPayment\Exceptions\QueryException;
use OmniPayment\Exceptions\RecurringException;
use OmniPayment\Exceptions\RefundException;
use OmniPayment\Exceptions\ReversalException;
use OmniPayment\Exceptions\SettlementException;
use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Exceptions\VerificationException;
use OmniPayment\Gateways\VakifbankPayflex\VakifbankPayflexGateway;
use OmniPayment\Models\AgricultureInstallment;
use OmniPayment\Models\Card;
use OmniPayment\Models\Order;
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
use OmniPayment\Models\Response\TransactionStatus;
use OmniPayment\PaymentClient;
use OmniPayment\Support\Hash\PayFlexHash;
use PHPUnit\Framework\TestCase;

final class VakifbankPayflexGatewayTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    public function testNonSecureSaleSendsVposXml(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-sale-1')),
        ], ['allow_non_secure' => true]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1050,
            currency: 'TRY',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-1001'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-sale-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Paid, $response->status);
        $this->assertSame('tx-sale-1', $response->transactionId);
        $this->assertSame('0000', $response->resultCode);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<VposRequest>', $body);
        $this->assertStringContainsString('<TransactionType>Sale</TransactionType>', $body);
        $this->assertStringContainsString('<CurrencyAmount>10.50</CurrencyAmount>', $body);
        $this->assertStringContainsString('<CurrencyCode>949</CurrencyCode>', $body);
        $this->assertStringContainsString('<Expiry>202912</Expiry>', $body);
        $this->assertStringContainsString('<Cvv>000</Cvv>', $body);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $body);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $body);
        $this->assertStringContainsString('<TransactionDeviceSource>0</TransactionDeviceSource>', $body);
        $this->assertStringNotContainsString('<ECI>', $body);
        $this->assertStringNotContainsString('<CAVV>', $body);
        $this->assertStringNotContainsString('<MpiTransactionId>', $body);
        $this->assertStringNotContainsString('<NumberOfInstallments>', $body);
        $this->assertSame(1, $response->installment);
    }

    public function testNonSecureSaleMapsUsdAndTl(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-usd-1')),
            new Response(200, [], $this->vposXml('Sale', 'tx-tl-1')),
        ], ['allow_non_secure' => true]);

        $gateway->pay(new PaymentRequest(
            amount: 1050,
            currency: 'USD',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-usd'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-usd-1',
        ));
        $gateway->pay(new PaymentRequest(
            amount: 1050,
            currency: 'TL',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-tl'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-tl-1',
        ));

        $this->assertStringContainsString('<CurrencyCode>840</CurrencyCode>', (string) $this->history[0]['request']->getBody());
        $this->assertStringContainsString('<CurrencyCode>949</CurrencyCode>', (string) $this->history[1]['request']->getBody());
    }

    public function testNonSecureSaleRejectsUnsupportedCurrency(): void
    {
        $gateway = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(\OmniPayment\Exceptions\GatewayException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1050,
            currency: 'CHF',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('order-chf'),
            clientIp: '1.1.1.1',
        ));
    }

    public function testNonSecureSaleIsDisabledByDefaultAndRequiresCvv(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: 1050,
                card: new Card('5521010140829928', '12', '2029', '000'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('Non-secure sale must be disabled by default.');
        } catch (PaymentException) {
        }

        $enabled = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(PaymentException::class);
        $enabled->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029'),
            clientIp: '1.1.1.1',
        ));
    }

    public function testThreeDSaleSendsFullSecureProvision(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-3d-1')),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 109,
            currency: 'TRY',
            card: new Card('4938410157705591', '12', '2029', '453'),
            order: new Order('order-3d-1'),
            clientIp: '1.1.1.1',
            installment: 3,
            transactionId: 'tx-3d-1',
            eci: '5',
            cavv: 'cavv-token',
            mpiTransactionId: 'enroll-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('tx-3d-1', $response->transactionId);
        $this->assertSame('0000', $response->resultCode);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<VposRequest>', $body);
        $this->assertStringContainsString('<TransactionType>Sale</TransactionType>', $body);
        $this->assertStringContainsString('<CurrencyAmount>1.09</CurrencyAmount>', $body);
        $this->assertStringContainsString('<Pan>4938410157705591</Pan>', $body);
        $this->assertStringContainsString('<Expiry>202912</Expiry>', $body);
        $this->assertStringContainsString('<ECI>05</ECI>', $body);
        $this->assertStringContainsString('<CAVV>cavv-token</CAVV>', $body);
        $this->assertStringContainsString('<MpiTransactionId>enroll-1</MpiTransactionId>', $body);
        $this->assertStringContainsString('<NumberOfInstallments>3</NumberOfInstallments>', $body);
        $this->assertStringContainsString('<TransactionDeviceSource>0</TransactionDeviceSource>', $body);
        $this->assertStringContainsString('<OrderId>order-3d-1</OrderId>', $body);
    }

    public function testThreeDSaleRejectsIncompleteOrHalfSecureFields(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->pay(new PaymentRequest(
                amount: 109,
                card: new Card('4938410157705591', '12', '2029', '453'),
                clientIp: '1.1.1.1',
                eci: '05',
                mpiTransactionId: 'enroll-1',
            ));
            $this->fail('Incomplete 3D fields must fail.');
        } catch (PaymentException) {
        }

        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 109,
            card: new Card('4938410157705591', '12', '2029', '453'),
            clientIp: '1.1.1.1',
            eci: '06',
            cavv: 'cavv-token',
            mpiTransactionId: 'enroll-1',
        ));
    }

    public function testRefundAndCancelUseReferenceTransactionId(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Refund', 'tx-refund-1')),
            new Response(200, [], $this->vposXml('Refund', 'tx-partial-1')),
            new Response(200, [], $this->vposXml('Cancel', 'tx-cancel-1')),
        ]);

        $refund = $gateway->refund(new RefundRequest(
            referenceTransactionId: 'tx-sale-1',
            amount: 1050,
            clientIp: '1.1.1.1',
            transactionId: 'tx-refund-1',
        ));
        $partial = $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'tx-sale-1',
            amount: 250,
            clientIp: '1.1.1.1',
            transactionId: 'tx-partial-1',
        ));
        $cancel = $gateway->cancel(new CancelRequest(
            referenceTransactionId: 'tx-sale-1',
            clientIp: '1.1.1.1',
            transactionId: 'tx-cancel-1',
        ));

        $this->assertTrue($refund->success);
        $this->assertSame(TransactionStatus::Refunded, $refund->status);
        $this->assertTrue($partial->success);
        $this->assertSame(TransactionStatus::Refunded, $partial->status);
        $this->assertTrue($cancel->success);
        $this->assertSame(TransactionStatus::Cancelled, $cancel->status);

        $refundBody = (string) $this->history[0]['request']->getBody();
        $partialBody = (string) $this->history[1]['request']->getBody();
        $cancelBody = (string) $this->history[2]['request']->getBody();

        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
            (string) $this->history[0]['request']->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<VposRequest>', $refundBody);
        $this->assertStringContainsString('<TransactionType>Refund</TransactionType>', $refundBody);
        $this->assertStringContainsString('<TransactionId>tx-refund-1</TransactionId>', $refundBody);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-sale-1</ReferenceTransactionId>', $refundBody);
        $this->assertStringContainsString('<CurrencyAmount>10.50</CurrencyAmount>', $refundBody);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $refundBody);
        $this->assertStringNotContainsString('<Pan>', $refundBody);
        $this->assertStringNotContainsString('<CurrencyCode>', $refundBody);
        $this->assertStringNotContainsString('<TransactionDeviceSource>', $refundBody);

        $this->assertStringContainsString('<TransactionType>Refund</TransactionType>', $partialBody);
        $this->assertStringContainsString('<CurrencyAmount>2.50</CurrencyAmount>', $partialBody);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-sale-1</ReferenceTransactionId>', $partialBody);

        $this->assertStringStartsWith('prmstr=<VposRequest>', $cancelBody);
        $this->assertStringContainsString('<TransactionType>Cancel</TransactionType>', $cancelBody);
        $this->assertStringContainsString('<TransactionId>tx-cancel-1</TransactionId>', $cancelBody);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-sale-1</ReferenceTransactionId>', $cancelBody);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $cancelBody);
        $this->assertStringNotContainsString('<Pan>', $cancelBody);
        $this->assertStringNotContainsString('<CurrencyAmount>', $cancelBody);
        $this->assertStringNotContainsString('<TransactionDeviceSource>', $cancelBody);
    }

    public function testReversalUsesReferenceTransactionIdWithoutCardOrAmount(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Reversal', 'tx-reversal-1')),
        ]);

        $response = $gateway->reversal(new ReversalRequest(
            referenceTransactionId: 'tx-sale-1',
            clientIp: '1.1.1.1',
            transactionId: 'tx-reversal-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(TransactionStatus::Reversed, $response->status);
        $this->assertSame('tx-reversal-1', $response->transactionId);
        $this->assertSame('0000', $response->resultCode);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
            (string) $this->history[0]['request']->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<VposRequest>', $body);
        $this->assertStringContainsString('<TransactionType>Reversal</TransactionType>', $body);
        $this->assertStringContainsString('<TransactionId>tx-reversal-1</TransactionId>', $body);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-sale-1</ReferenceTransactionId>', $body);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $body);
        $this->assertStringNotContainsString('<Pan>', $body);
        $this->assertStringNotContainsString('<CurrencyAmount>', $body);
        $this->assertStringNotContainsString('<TransactionDeviceSource>', $body);
    }

    public function testReversalRequiresReferenceAndClientIp(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->reversal(new ReversalRequest(
                referenceTransactionId: '',
                clientIp: '1.1.1.1',
            ));
            $this->fail('Reversal without ReferenceTransactionId must fail.');
        } catch (ReversalException) {
        }

        $this->expectException(ReversalException::class);
        $gateway->reversal(new ReversalRequest(
            referenceTransactionId: 'tx-sale-1',
        ));
    }

    public function testRefundAndCancelRequireClientIpAndAmount(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->refund(new RefundRequest(
                referenceTransactionId: 'tx-sale-1',
                clientIp: '1.1.1.1',
            ));
            $this->fail('Refund without amount must fail.');
        } catch (RefundException) {
        }

        try {
            $gateway->cancel(new CancelRequest(
                referenceTransactionId: 'tx-sale-1',
            ));
            $this->fail('Cancel without clientIp must fail.');
        } catch (CancelException) {
        }

        $this->expectException(RefundException::class);
        $gateway->partialRefund(new PartialRefundRequest(
            referenceTransactionId: 'tx-sale-1',
            amount: 0,
            clientIp: '1.1.1.1',
        ));
    }

    public function testPreAuthAndCaptureUseClassicVpos(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Auth', 'tx-auth-1')),
            new Response(200, [], $this->vposXml('Capture', 'tx-capture-1')),
        ]);

        $auth = $gateway->preAuth(new PreAuthRequest(
            amount: 1050,
            currency: 'TRY',
            card: new Card('4938410157705591', '12', '2029', '453'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-auth-1',
            eci: '05',
            cavv: 'cavv-token',
            mpiTransactionId: 'enroll-1',
        ));
        $capture = $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'tx-auth-1',
            amount: 1050,
            currency: 'TRY',
            clientIp: '1.1.1.1',
            transactionId: 'tx-capture-1',
        ));

        $this->assertTrue($auth->success);
        $this->assertSame(TransactionStatus::Authorized, $auth->status);
        $this->assertSame('tx-auth-1', $auth->transactionId);
        $this->assertTrue($capture->success);
        $this->assertSame(TransactionStatus::Captured, $capture->status);

        $authBody = (string) $this->history[0]['request']->getBody();
        $captureBody = (string) $this->history[1]['request']->getBody();

        $this->assertStringStartsWith('prmstr=<VposRequest>', $authBody);
        $this->assertStringContainsString('<TransactionType>Auth</TransactionType>', $authBody);
        $this->assertStringContainsString('<Pan>4938410157705591</Pan>', $authBody);
        $this->assertStringContainsString('<Expiry>202912</Expiry>', $authBody);
        $this->assertStringContainsString('<ECI>05</ECI>', $authBody);
        $this->assertStringContainsString('<CAVV>cavv-token</CAVV>', $authBody);
        $this->assertStringContainsString('<MpiTransactionId>enroll-1</MpiTransactionId>', $authBody);
        $this->assertStringContainsString('<TransactionDeviceSource>0</TransactionDeviceSource>', $authBody);

        $this->assertStringStartsWith('prmstr=<VposRequest>', $captureBody);
        $this->assertStringContainsString('<TransactionType>Capture</TransactionType>', $captureBody);
        $this->assertStringContainsString('<TransactionId>tx-capture-1</TransactionId>', $captureBody);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-auth-1</ReferenceTransactionId>', $captureBody);
        $this->assertStringContainsString('<CurrencyAmount>10.50</CurrencyAmount>', $captureBody);
        $this->assertStringContainsString('<CurrencyCode>949</CurrencyCode>', $captureBody);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $captureBody);
        $this->assertStringNotContainsString('<Pan>', $captureBody);
        $this->assertStringNotContainsString('<TransactionDeviceSource>', $captureBody);
    }

    public function testPreAuthAndCaptureRejectInvalidRequests(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->preAuth(new PreAuthRequest(
                amount: 1050,
                card: new Card('4938410157705591', '12', '2029', '453'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('Non-secure pre-auth must be disabled by default.');
        } catch (PaymentException) {
        }

        $this->expectException(CaptureException::class);
        $gateway->capture(new CaptureRequest(
            referenceTransactionId: 'tx-auth-1',
            amount: 1050,
        ));
    }

    public function testQueryParsesSearchResponse(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<SearchResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
  </ResponseInfo>
  <PagedResponseInfo>
    <PageIndex>1</PageIndex>
    <PageSize>10</PageSize>
    <TotalItemCount>1</TotalItemCount>
  </PagedResponseInfo>
  <TransactionSearchResultInfo>
    <TransactionSearchResultInfo>
      <TransactionType>Sale</TransactionType>
      <TransactionId>tx-sale-1</TransactionId>
      <OrderId>order-1001</OrderId>
      <ResultCode>0000</ResultCode>
      <AuthCode>11234</AuthCode>
      <CurrencyAmount>10.50</CurrencyAmount>
      <CurrencyCode>949</CurrencyCode>
    </TransactionSearchResultInfo>
  </TransactionSearchResultInfo>
</SearchResponse>
XML;

        $gateway = $this->gateway([new Response(200, [], $xml)]);
        $response = $gateway->query(new QueryRequest(
            transactionId: 'tx-sale-1',
            startDate: '2026-12-01',
            endDate: '2026-12-25',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('0000', $response->resultCode);
        $this->assertSame('tx-sale-1', $response->transactions[0]['TransactionId']);
        $this->assertSame('order-1001', $response->transactions[0]['OrderId']);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/Search.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<SearchRequest>', $body);
        $this->assertStringContainsString('<HostMerchantId>000100000013506</HostMerchantId>', $body);
        $this->assertStringContainsString('<MerchantPassword>123456</MerchantPassword>', $body);
        $this->assertStringContainsString('<TransactionId>tx-sale-1</TransactionId>', $body);
        $this->assertStringContainsString('<StartDate>2026-12-01</StartDate>', $body);
        $this->assertStringContainsString('<EndDate>2026-12-25</EndDate>', $body);
        $this->assertStringNotContainsString('<MerchantId>', $body);
    }

    public function testQueryByOrderIdAndEmptyResult(): void
    {
        $xml = <<<XML
<SearchResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
  </ResponseInfo>
  <PagedResponseInfo>
    <TotalItemCount>0</TotalItemCount>
  </PagedResponseInfo>
</SearchResponse>
XML;

        $gateway = $this->gateway([new Response(200, [], $xml)]);
        $response = $gateway->query(new QueryRequest(orderId: 'order-missing'));

        $this->assertTrue($response->success);
        $this->assertSame([], $response->transactions);
        $this->assertStringContainsString('<OrderId>order-missing</OrderId>', (string) $this->history[0]['request']->getBody());
        $this->assertStringNotContainsString('<TransactionId>', (string) $this->history[0]['request']->getBody());
    }

    public function testQueryRequiresTransactionIdOrOrderId(): void
    {
        $gateway = $this->gateway([]);

        $this->expectException(QueryException::class);
        $gateway->query(new QueryRequest());
    }

    public function testSettlementParsesTypeAndCurrencyTotals(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<SettlementResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
  </ResponseInfo>
  <HostMerchantId>000100000013506</HostMerchantId>
  <TotalCount>50</TotalCount>
  <Sale>
    <Items>
      <TotalItem>
        <TotalCount>12</TotalCount>
        <TotalAmount>1232.00</TotalAmount>
        <CurrencyCode>949</CurrencyCode>
      </TotalItem>
      <TotalItem>
        <TotalCount>23</TotalCount>
        <TotalAmount>123.00</TotalAmount>
        <CurrencyCode>840</CurrencyCode>
      </TotalItem>
    </Items>
  </Sale>
  <Refund>
    <Items>
      <TotalItem>
        <TotalCount>41</TotalCount>
        <TotalAmount>432.00</TotalAmount>
        <CurrencyCode>949</CurrencyCode>
      </TotalItem>
    </Items>
  </Refund>
</SettlementResponse>
XML;

        $gateway = $this->gateway([new Response(200, [], $xml)]);
        $response = $gateway->settlement(new SettlementRequest('2026-12-01', '2026-12-25'));

        $this->assertTrue($response->success);
        $this->assertSame(50, $response->totalCount);
        $this->assertCount(3, $response->totals);
        $this->assertSame('Sale', $response->totals[0]->type);
        $this->assertSame(12, $response->totals[0]->count);
        $this->assertSame(123200, $response->totals[0]->amount);
        $this->assertSame('TRY', $response->totals[0]->currency);
        $this->assertSame('USD', $response->totals[1]->currency);
        $this->assertSame('Refund', $response->totals[2]->type);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/Settlement.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<SettlementRequest>', $body);
        $this->assertStringContainsString('<HostMerchantId>000100000013506</HostMerchantId>', $body);
        $this->assertStringContainsString('<StartDate>2026-12-01</StartDate>', $body);
        $this->assertStringContainsString('<EndDate>2026-12-25</EndDate>', $body);
    }

    public function testSettlementDetailPaginatesSuccessfulTransactions(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<SettlementDetailResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
  </ResponseInfo>
  <PagedResponseInfo>
    <PageIndex>1</PageIndex>
    <PageSize>25</PageSize>
    <TotalItemCount>2</TotalItemCount>
  </PagedResponseInfo>
  <TransactionSearchResultInfo>
    <PaymentTransactionInfo>
      <AuthCode>11234</AuthCode>
      <CurrencyAmount>20.00</CurrencyAmount>
      <CurrencyCode>949</CurrencyCode>
      <TransactionId>tx-sale-1</TransactionId>
      <OrderId>order-1001</OrderId>
    </PaymentTransactionInfo>
    <PaymentTransactionInfo>
      <AuthCode>11235</AuthCode>
      <CurrencyAmount>2.00</CurrencyAmount>
      <CurrencyCode>949</CurrencyCode>
      <TransactionId>tx-refund-1</TransactionId>
      <OrderId>order-1001</OrderId>
    </PaymentTransactionInfo>
  </TransactionSearchResultInfo>
</SettlementDetailResponse>
XML;

        $gateway = $this->gateway([new Response(200, [], $xml)]);
        $response = $gateway->settlementDetail(new SettlementDetailRequest(
            startDate: '2026-12-01',
            endDate: '2026-12-25',
            pageIndex: 1,
            pageSize: 25,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(1, $response->pageIndex);
        $this->assertSame(25, $response->pageSize);
        $this->assertSame(2, $response->totalItemCount);
        $this->assertCount(2, $response->transactions);
        $this->assertSame('tx-sale-1', $response->transactions[0]['TransactionId']);
        $this->assertSame('tx-refund-1', $response->transactions[1]['TransactionId']);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SettlementDetail.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<SettlementDetailRequest>', $body);
        $this->assertStringContainsString('<PageIndex>1</PageIndex>', $body);
        $this->assertStringContainsString('<PageSize>25</PageSize>', $body);

        $invalid = $this->gateway([]);
        $this->expectException(SettlementException::class);
        $invalid->settlementDetail(new SettlementDetailRequest('2026-12-01', '2026-12-25', pageSize: 51));
    }

    public function testOpenBatchUsesTerminalAndParsesTotals(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<SucceededOpenBatchTransactionsResponse>
  <ResponseInfo>
    <Status>Success</Status>
    <ResponseCode>0000</ResponseCode>
    <ResponseMessage>Succeeded.</ResponseMessage>
  </ResponseInfo>
  <HostMerchantId>000100000013506</HostMerchantId>
  <HostTerminalId>VP000579</HostTerminalId>
  <BatchNo>86</BatchNo>
  <TotalCount>12</TotalCount>
  <Sale>
    <Items>
      <TotalItem>
        <TotalCount>12</TotalCount>
        <TotalAmount>1232.00</TotalAmount>
        <CurrencyCode>949</CurrencyCode>
      </TotalItem>
    </Items>
  </Sale>
</SucceededOpenBatchTransactionsResponse>
XML;

        $gateway = $this->gateway([new Response(200, [], $xml)]);
        $response = $gateway->openBatch();

        $this->assertTrue($response->success);
        $this->assertSame('VP000579', $response->terminalId);
        $this->assertSame('86', $response->batchNo);
        $this->assertSame(12, $response->totalCount);
        $this->assertSame(123200, $response->totals[0]->amount);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SucceededOpenBatchTransactions.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<SucceededOpenBatchTransactionsRequest>', $body);
        $this->assertStringContainsString('<HostTerminalId>VP000579</HostTerminalId>', $body);

        $override = $this->gateway([new Response(200, [], $xml)]);
        $override->openBatch(new OpenBatchRequest('VP000001'));
        $this->assertStringContainsString('<HostTerminalId>VP000001</HostTerminalId>', (string) $this->history[0]['request']->getBody());
    }

    public function testThreeDEnrollmentPostsClassicMpiFormAndBuildsAcsForm(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8" ?>
<IPaySecure>
  <Message ID="md-token">
    <VERes>
      <Version>1.0.2</Version>
      <Status>Y</Status>
      <PaReq>pareq-token</PaReq>
      <ACSUrl>https://acs.example/start</ACSUrl>
      <TermUrl>https://3dsecuretest.vakifbank.com.tr/MPIAPI/MPI_PARes.aspx</TermUrl>
      <MD>md-token</MD>
      <ACTUALBRAND>100</ACTUALBRAND>
    </VERes>
  </Message>
  <VerifyEnrollmentRequestId>enroll-1</VerifyEnrollmentRequestId>
  <MessageErrorCode>200</MessageErrorCode>
</IPaySecure>
XML;

        $gateway = $this->gateway([
            new Response(200, ['Content-Type' => 'application/xml'], $xml),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 109,
            card: new Card('4938410157705591', '12', '2029', '453', 'Test User'),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            verifyEnrollmentRequestId: 'enroll-1',
            installment: 3,
            clientIp: '1.1.1.1',
            order: new Order('order-1001'),
        ));

        $this->assertTrue($form->enrolled);
        $this->assertSame('Y', $form->status);
        $this->assertSame('enroll-1', $form->verifyEnrollmentRequestId);
        $this->assertStringContainsString('https://acs.example/start', $form->html);
        $this->assertSame('pareq-token', $form->fields['PaReq']);
        $this->assertSame('https://3dsecuretest.vakifbank.com.tr/MPIAPI/MPI_PARes.aspx', $form->fields['TermUrl']);
        $this->assertSame('md-token', $form->fields['MD']);
        $this->assertStringContainsString('name="TermUrl"', $form->html);

        $request = $this->history[0]['request'];
        $this->assertSame(
            'https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx',
            (string) $request->getUri(),
        );
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));

        parse_str((string) $request->getBody(), $payload);
        $this->assertSame('000100000013506', $payload['MerchantId']);
        $this->assertSame('123456', $payload['MerchantPassword']);
        $this->assertSame('enroll-1', $payload['VerifyEnrollmentRequestId']);
        $this->assertSame('4938410157705591', $payload['Pan']);
        $this->assertSame('2912', $payload['ExpiryDate']);
        $this->assertSame('1.09', $payload['PurchaseAmount']);
        $this->assertSame('949', $payload['Currency']);
        $this->assertSame('100', $payload['BrandName']);
        $this->assertSame('https://merchant.example/ok', $payload['SuccessUrl']);
        $this->assertSame('https://merchant.example/fail', $payload['FailureUrl']);
        $this->assertSame('3', $payload['InstallmentCount']);
        $this->assertSame('Test User', $payload['CardHoldersName']);
        $this->assertSame('1.1.1.1', $payload['ClientIp']);
        $this->assertSame('order-1001', $payload['SessionInfo']);
        $this->assertArrayNotHasKey('Cvv', $payload);
    }

    public function testThreeDEnrollmentDoesNotBuildFormWhenCardIsNotEnrolled(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<IPaySecure>
  <Message ID="913ba68c1fef4c96bcc551dc99197e1b6d7fb9d5"/>
  <VERes>
    <Version>1.0.2</Version>
    <Status>N</Status>
    <ACTUALBRAND>100</ACTUALBRAND>
  </VERes>
</IPaySecure>
XML;

        $gateway = $this->gateway([
            new Response(200, ['Content-Type' => 'application/xml'], $xml),
        ]);

        $form = $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 109,
            card: new Card('4938410157705591', '12', '2029', '453'),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            verifyEnrollmentRequestId: 'enroll-n',
        ));

        $this->assertFalse($form->enrolled);
        $this->assertSame('N', $form->status);
        $this->assertSame('', $form->html);
        $this->assertSame([], $form->fields);
    }

    public function testThreeDEnrollmentRejectsCallbackUrlContainingCvv(): void
    {
        $gateway = $this->gateway([]);

        $this->expectException(VerificationException::class);
        $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 109,
            card: new Card('4938410157705591', '12', '2029', '453'),
            successUrl: 'https://merchant.example/ok?cvv=000',
            failureUrl: 'https://merchant.example/fail',
        ));
    }

    public function testVerifyAcceptsFullSecureCallbackAndRejectsBadHash(): void
    {
        $gateway = $this->gateway([]);
        $payload = $this->callbackPayload();

        $ok = $gateway->verify($this->verifyRequest($payload));

        $this->assertTrue($ok->success);
        $this->assertSame('enroll-1', $ok->mpiTransactionId);
        $this->assertSame('05', $ok->eci);
        $this->assertSame(109, $ok->amount);
        $this->assertSame('TRY', $ok->currency);
        $this->assertArrayNotHasKey('Pan', $ok->raw);

        $payload['Hash'] = 'invalid';
        $this->expectException(VerificationException::class);
        $gateway->verify($this->verifyRequest($payload));
    }

    public function testVerifyRequiresHashAndRejectsHalfSecureOrMismatchedEnrollment(): void
    {
        $gateway = $this->gateway([]);

        $missingHash = $this->callbackPayload();
        unset($missingHash['Hash']);
        try {
            $gateway->verify($this->verifyRequest($missingHash));
            $this->fail('Missing hash must fail.');
        } catch (VerificationException) {
        }

        $halfSecure = $this->callbackPayload([
            'Status' => 'A',
            'Eci' => '06',
        ]);
        try {
            $gateway->verify($this->verifyRequest($halfSecure));
            $this->fail('Half secure callback must fail.');
        } catch (VerificationException) {
        }

        $mismatch = $this->callbackPayload();
        $this->expectException(VerificationException::class);
        $gateway->verify(new VerifyRequest(
            payload: $mismatch,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 200,
            currency: 'TRY',
        ));
    }

    public function testPaymentClientFactoryUsesVakifbank(): void
    {
        $client = PaymentClient::make('vakifbank', $this->config() + ['allow_non_secure' => true], [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->vposXml('Sale', 'tx-client-1')),
            ]),
        ]);

        $response = $client->pay(new PaymentRequest(
            amount: 2000,
            card: new Card('4938410109068353', '12', '29', '503'),
            clientIp: '1.1.1.1',
        ));

        $this->assertSame('vakifbank', $client->gateway()->name());
        $this->assertTrue($response->success);
        $this->assertSame('tx-client-1', $response->transactionId);
    }

    public function testCreateCustomerSendsUiServiceXml(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml('CreateCustomerResponse', 'müşteri1')),
        ]);

        $response = $gateway->createCustomer(new CreateCustomerRequest(
            customerNumber: 'müşteri1',
            name: 'Test User',
            email: 'user@example.com',
            phone: '902124443322',
        ));

        $this->assertTrue($response->success);
        $this->assertFalse($response->alreadyExists);
        $this->assertSame('müşteri1', $response->customerNumber);
        $this->assertSame('0000', $response->resultCode);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/CreateCustomer.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<CreateCustomerRequest>', $body);
        $this->assertStringContainsString('<HostMerchantId>000100000013506</HostMerchantId>', $body);
        $this->assertStringContainsString('<MerchantPassword>123456</MerchantPassword>', $body);
        $this->assertStringContainsString('<CustomerNumber>müşteri1</CustomerNumber>', $body);
        $this->assertStringContainsString('<Name>Test User</Name>', $body);
        $this->assertStringContainsString('<EmailAddress>user@example.com</EmailAddress>', $body);
        $this->assertStringContainsString('<Phone>902124443322</Phone>', $body);
        $this->assertStringContainsString('<MobilePhone>902124443322</MobilePhone>', $body);
    }

    public function testCreateCustomerTreatsExistingRecordAsSuccess(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml('CreateCustomerResponse', '1001', 'Error', '9110', 'Already exists')),
        ]);

        $response = $gateway->createCustomer(new CreateCustomerRequest('1001', 'Test User'));

        $this->assertTrue($response->success);
        $this->assertTrue($response->alreadyExists);
        $this->assertSame('9110', $response->resultCode);
    }

    public function testTokenizeReturnsPanCodeAndRequiresHolderName(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml(
                'CreateCustomerPanResponse',
                'müşteri1',
                panCode: '112314AASDFSAASDASDFA234',
            )),
        ]);

        $response = $gateway->tokenize(new TokenizeRequest(
            'müşteri1',
            new Card('5521010140829928', '12', '2029', holderName: 'Test User'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame('112314AASDFSAASDASDFA234', $response->panCode);
        $this->assertSame('müşteri1', $response->customerNumber);
        $this->assertArrayNotHasKey('Pan', $response->raw);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/CreateCustomerPan.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<CreateCustomerPanRequest>', $body);
        $this->assertStringContainsString('<CustomerNumber>müşteri1</CustomerNumber>', $body);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $body);
        $this->assertStringContainsString('<ExpireDate>202912</ExpireDate>', $body);
        $this->assertStringContainsString('<CardHolderName>Test User</CardHolderName>', $body);

        $missingHolder = $this->gateway([]);
        $this->expectException(TokenizationException::class);
        $missingHolder->tokenize(new TokenizeRequest(
            'müşteri1',
            new Card('5521010140829928', '12', '2029'),
        ));
    }

    public function testTokenizeRejectsAlreadyRegisteredCard(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml(
                'CreateCustomerPanResponse',
                'müşteri1',
                'Error',
                '9595',
                'Kayıt Zaten Mevcut',
            )),
        ]);

        $this->expectException(TokenizationException::class);
        $gateway->tokenize(new TokenizeRequest(
            'müşteri1',
            new Card('5521010140829928', '12', '2029', holderName: 'Test User'),
        ));
    }

    public function testDeleteCardSendsPanCode(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml(
                'DeleteCustomerPanResponse',
                'müşteri1',
                panCode: '112314AASDFSAASDASDFA234',
            )),
        ]);

        $response = $gateway->deleteCard(new DeleteCardRequest('müşteri1', '112314AASDFSAASDASDFA234'));

        $this->assertTrue($response->success);
        $this->assertSame('112314AASDFSAASDASDFA234', $response->panCode);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/DeleteCustomerPan.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<DeleteCustomerPanRequest>', $body);
        $this->assertStringContainsString('<CustomerNumber>müşteri1</CustomerNumber>', $body);
        $this->assertStringContainsString('<PanCode>112314AASDFSAASDASDFA234</PanCode>', $body);
        $this->assertStringNotContainsString('<Pan>', $body);
    }

    public function testListCardsUsesSearchCustomerPanAndStripsSecrets(): void
    {
        $xml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">
  <soap:Body>
    <SearchCustomerPanResponse xmlns="PayFlexVPosUIServerWebService">
      <SearchCustomerPanResult>
        <ResponseInfo>
          <Status>Success</Status>
          <ResponseCode>0000</ResponseCode>
          <ResponseMessage>Succeeded.</ResponseMessage>
        </ResponseInfo>
        <CustomerPans>
          <CustomerPanInfo>
            <CustomerPanId>11</CustomerPanId>
            <Pan>5521010140829928</Pan>
            <Cvv>000</Cvv>
            <PanMasked>552101******9928</PanMasked>
            <PanEncrypt>encrypted</PanEncrypt>
            <ExpireDate>202912</ExpireDate>
            <CustomerId>7</CustomerId>
            <PanCode>112314AASDFSAASDASDFA234</PanCode>
            <CardHolderName>Test User</CardHolderName>
            <IsActive>true</IsActive>
            <CustomerNumber>1001</CustomerNumber>
          </CustomerPanInfo>
          <CustomerPanInfo>
            <CustomerPanId>12</CustomerPanId>
            <PanMasked>493841******5591</PanMasked>
            <ExpireDate>202811</ExpireDate>
            <CustomerId>7</CustomerId>
            <PanCode>PANCODESECOND</PanCode>
            <CardHolderName>Test User</CardHolderName>
            <IsActive>false</IsActive>
            <CustomerNumber>1001</CustomerNumber>
          </CustomerPanInfo>
        </CustomerPans>
      </SearchCustomerPanResult>
    </SearchCustomerPanResponse>
  </soap:Body>
</soap:Envelope>
XML;
        $gateway = $this->gateway([
            new Response(200, ['Content-Type' => 'text/xml'], $xml),
        ]);

        $response = $gateway->listCards(new ListCardsRequest('1001'));

        $this->assertTrue($response->success);
        $this->assertSame('1001', $response->customerNumber);
        $this->assertCount(2, $response->cards);
        $this->assertSame('112314AASDFSAASDASDFA234', $response->cards[0]->panCode);
        $this->assertSame('552101******9928', $response->cards[0]->panMasked);
        $this->assertSame('202912', $response->cards[0]->expireDate);
        $this->assertTrue($response->cards[0]->isActive);
        $this->assertFalse($response->cards[1]->isActive);
        $this->assertArrayNotHasKey('Pan', $response->raw['CustomerPans']['CustomerPanInfo'][0]);
        $this->assertArrayNotHasKey('Cvv', $response->raw['CustomerPans']['CustomerPanInfo'][0]);
        $this->assertArrayNotHasKey('PanEncrypt', $response->raw['CustomerPans']['CustomerPanInfo'][0]);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/MerchantServices.asmx',
            (string) $request->getUri(),
        );
        $this->assertSame('"PayFlexVPosUIServerWebService/SearchCustomerPan"', $request->getHeaderLine('SOAPAction'));
        $this->assertStringContainsString('<SearchCustomerPan xmlns="PayFlexVPosUIServerWebService">', $body);
        $this->assertStringContainsString('<HostMerchantId>000100000013506</HostMerchantId>', $body);
        $this->assertStringContainsString('<CustomerNumber>1001</CustomerNumber>', $body);
        $this->assertStringContainsString('<IsMerchantPan>false</IsMerchantPan>', $body);
        $this->assertStringContainsString('<PageIndex>1</PageIndex>', $body);
        $this->assertStringContainsString('<PageSize>50</PageSize>', $body);
        $this->assertStringNotContainsString('<Pan>', $body);
    }

    public function testListCardsRequiresCustomerNumber(): void
    {
        $gateway = $this->gateway([]);
        $this->expectException(TokenizationException::class);
        $gateway->listCards(new ListCardsRequest(''));
    }

    public function testPanCodeSaleDoesNotRequireNonSecureFlagOrCard(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-token-1')),
        ]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 9050,
            currency: 'TRY',
            order: new Order('order-token-1'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-token-1',
            panCode: '112314AASDFSAASDASDFA234',
            customerNumber: 'FTAVPOSVKF1388',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('tx-token-1', $response->transactionId);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx',
            (string) $this->history[0]['request']->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<VposRequest>', $body);
        $this->assertStringContainsString('<TransactionType>Sale</TransactionType>', $body);
        $this->assertStringContainsString('<CurrencyAmount>90.50</CurrencyAmount>', $body);
        $this->assertStringContainsString('<PanCode>112314AASDFSAASDASDFA234</PanCode>', $body);
        $this->assertStringContainsString('<CustomerNumber>FTAVPOSVKF1388</CustomerNumber>', $body);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $body);
        $this->assertStringContainsString('<TransactionDeviceSource>0</TransactionDeviceSource>', $body);
        $this->assertStringContainsString('<OrderId>order-token-1</OrderId>', $body);
        $this->assertStringNotContainsString('<Pan>', $body);
        $this->assertStringNotContainsString('<Cvv>', $body);
        $this->assertStringNotContainsString('<Expiry>', $body);
        $this->assertStringNotContainsString('<ECI>', $body);
        $this->assertStringNotContainsString('<CAVV>', $body);
    }

    public function testInstallmentSaleSendsNumberOfInstallmentsAndRejectsZero(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-inst-1', '3')),
        ], ['allow_non_secure' => true]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            installment: 3,
            transactionId: 'tx-inst-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame(3, $response->installment);
        $this->assertStringContainsString('<NumberOfInstallments>3</NumberOfInstallments>', (string) $this->history[0]['request']->getBody());

        $invalid = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(PaymentException::class);
        $invalid->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            installment: 0,
        ));
    }

    public function testVerifyMatchesCallbackInstallmentCount(): void
    {
        $gateway = $this->gateway([]);
        $payload = $this->callbackPayload(['InstallmentCount' => '3']);

        $verified = $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 109,
            currency: 'TRY',
            installment: 3,
        ));

        $this->assertTrue($verified->success);
        $this->assertSame(3, $verified->installment);

        $this->expectException(VerificationException::class);
        $gateway->verify(new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 109,
            currency: 'TRY',
            installment: 2,
        ));
    }

    public function testVftSearchAndVftSale(): void
    {
        $searchXml = <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>VFTSearch</TransactionType>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <VftAmount>10.36</VftAmount>
  <CurrencyAmount>10.00</CurrencyAmount>
  <CurrencyCode>949</CurrencyCode>
  <TransactionId>tx-vft-search-1</TransactionId>
  <NumberOfInstallments>05</NumberOfInstallments>
</VposResponse>
XML;
        $saleXml = $this->vposXml('VFTSale', 'tx-vft-sale-1', '2', '10.37');

        $gateway = $this->gateway([
            new Response(200, [], $searchXml),
            new Response(200, [], $saleXml),
        ], ['allow_non_secure' => true]);

        $quote = $gateway->queryInstallments(new InstallmentQueryRequest(
            amount: 1000,
            card: new Card('5521010140829928', '12', '2029', '000'),
            installment: 5,
            clientIp: '1.1.1.1',
            transactionId: 'tx-vft-search-1',
        ));

        $this->assertTrue($quote->success);
        $this->assertSame(5, $quote->installment);
        $this->assertSame(1000, $quote->amount);
        $this->assertSame(1036, $quote->vftAmount);
        $this->assertSame('TRY', $quote->currency);

        $searchBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>VFTSearch</TransactionType>', $searchBody);
        $this->assertStringContainsString('<NumberOfInstallments>5</NumberOfInstallments>', $searchBody);
        $this->assertStringContainsString('<CurrencyAmount>10.00</CurrencyAmount>', $searchBody);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $searchBody);

        $sale = $gateway->vftPay(new PaymentRequest(
            amount: 1010,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            installment: 2,
            transactionId: 'tx-vft-sale-1',
        ));

        $this->assertTrue($sale->success);
        $this->assertSame(2, $sale->installment);
        $this->assertSame(1037, $sale->vftAmount);

        $saleBody = (string) $this->history[1]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>VFTSale</TransactionType>', $saleBody);
        $this->assertStringContainsString('<NumberOfInstallments>2</NumberOfInstallments>', $saleBody);
        $this->assertStringContainsString('<CurrencyAmount>10.10</CurrencyAmount>', $saleBody);
        $this->assertStringNotContainsString('<ECI>', $saleBody);
    }

    public function testVftSaleRequiresInstallmentAndNonSecureFlag(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->vftPay(new PaymentRequest(
                amount: 1010,
                card: new Card('5521010140829928', '12', '2029', '000'),
                clientIp: '1.1.1.1',
                installment: 1,
            ));
            $this->fail('VFTSale must require installment of 2 or more.');
        } catch (PaymentException) {
        }

        $this->expectException(PaymentException::class);
        $gateway->vftPay(new PaymentRequest(
            amount: 1010,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            installment: 2,
        ));
    }

    public function testPointSearchAndPointSaleUsePointFields(): void
    {
        $searchXml = <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>PointSearch</TransactionType>
  <TransactionId>tx-point-search-1</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <TotalPoint>119.26</TotalPoint>
</VposResponse>
XML;
        $gateway = $this->gateway([
            new Response(200, [], $searchXml),
            new Response(200, [], $this->vposXml('PointSale', 'tx-point-sale-1')),
        ], ['allow_non_secure' => true]);

        $points = $gateway->queryPoints(new PointQueryRequest(
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-point-search-1',
        ));

        $this->assertTrue($points->success);
        $this->assertSame(11926, $points->totalPoint);

        $searchBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>PointSearch</TransactionType>', $searchBody);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $searchBody);
        $this->assertStringContainsString('<Expiry>202912</Expiry>', $searchBody);
        $this->assertStringNotContainsString('<CurrencyAmount>', $searchBody);

        $sale = $gateway->payWithPoints(new PointSaleRequest(
            amount: 1007,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-point-sale-1',
        ));

        $this->assertTrue($sale->success);
        $saleBody = (string) $this->history[1]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>PointSale</TransactionType>', $saleBody);
        $this->assertStringContainsString('<PointAmount>10.07</PointAmount>', $saleBody);
        $this->assertStringContainsString('<PointCode>949</PointCode>', $saleBody);
        $this->assertStringNotContainsString('<CurrencyAmount>', $saleBody);
        $this->assertStringNotContainsString('<ECI>', $saleBody);
    }

    public function testPointSaleRequiresNonSecureFlagAndPointSearchRequiresClientIp(): void
    {
        $gateway = $this->gateway([]);

        try {
            $gateway->payWithPoints(new PointSaleRequest(
                amount: 1007,
                card: new Card('5521010140829928', '12', '2029', '000'),
                clientIp: '1.1.1.1',
            ));
            $this->fail('Non-secure PointSale must be disabled by default.');
        } catch (PaymentException) {
        }

        $this->expectException(PointException::class);
        $gateway->queryPoints(new PointQueryRequest(
            card: new Card('5521010140829928', '12', '2029', '000'),
        ));
    }

    public function testAgricultureSaleLimitPlanAndFlexRefund(): void
    {
        $limitXml = <<<XML
<VposResponse>
  <TransactionType>TKLimitSearch</TransactionType>
  <TransactionId>tx-tk-limit-1</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <LimitSearchResults>
    <LimitSearchResult type="Genel Ana Bayi" limit="30000.00"/>
    <LimitSearchResult type="Ozel Panko Birlik" limit="100.00"/>
  </LimitSearchResults>
</VposResponse>
XML;
        $planXml = <<<XML
<VposResponse>
  <TransactionType>TKPlanSearch</TransactionType>
  <TransactionId>tx-tk-plan-1</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>Başarılı</ResultDetail>
  <PlanSearchResults>
    <PlanSearchResult maturityPeriod="8" frequency="1"/>
    <PlanSearchResult maturityPeriod="3" frequency="3"/>
  </PlanSearchResults>
</VposResponse>
XML;
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('TKSale', 'tx-tk-sale-1')),
            new Response(200, [], $this->vposXml('TKFlexSale', 'tx-tk-flex-1', '2')),
            new Response(200, [], $limitXml),
            new Response(200, [], $planXml),
            new Response(200, [], $this->vposXml('Refund', 'tx-tk-refund-1')),
        ], ['allow_non_secure' => true]);

        $card = new Card('5521010140829928', '12', '2029', '000');
        $sale = $gateway->agricultureSale(new AgricultureSaleRequest(
            amount: 160000,
            card: $card,
            maturityPeriod: 4,
            frequency: 1,
            clientIp: '1.1.1.1',
            transactionId: 'tx-tk-sale-1',
        ));
        $this->assertTrue($sale->success);

        $saleBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>TKSale</TransactionType>', $saleBody);
        $this->assertStringContainsString('<CurrencyAmount>1600.00</CurrencyAmount>', $saleBody);
        $this->assertStringContainsString('<MaturityPeriod>4</MaturityPeriod>', $saleBody);
        $this->assertStringContainsString('<Frequency>1</Frequency>', $saleBody);
        $this->assertStringNotContainsString('<NumberOfInstallments>', $saleBody);

        $flex = $gateway->agricultureFlexSale(new AgricultureFlexSaleRequest(
            amount: 9050,
            card: $card,
            installments: [
                new AgricultureInstallment('20200201', 8000),
                new AgricultureInstallment('20200528', 1050),
            ],
            clientIp: '1.1.1.1',
            transactionId: 'tx-tk-flex-1',
        ));
        $this->assertTrue($flex->success);

        $flexBody = (string) $this->history[1]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>TKFlexSale</TransactionType>', $flexBody);
        $this->assertStringContainsString('<CustomInstallment date="20200201" amount="80.00"/>', $flexBody);
        $this->assertStringContainsString('<CustomInstallment date="20200528" amount="10.50"/>', $flexBody);
        $this->assertStringContainsString('<NumberOfInstallments>2</NumberOfInstallments>', $flexBody);

        $limits = $gateway->agricultureLimit(new AgricultureCardRequest(
            card: $card,
            clientIp: '1.1.1.1',
            transactionId: 'tx-tk-limit-1',
        ));
        $this->assertTrue($limits->success);
        $this->assertSame('Genel Ana Bayi', $limits->limits[0]['type']);
        $this->assertSame(3000000, $limits->limits[0]['limit']);
        $this->assertSame(10000, $limits->limits[1]['limit']);

        $plans = $gateway->agriculturePlan(new AgricultureCardRequest(
            card: $card,
            clientIp: '1.1.1.1',
            transactionId: 'tx-tk-plan-1',
        ));
        $this->assertTrue($plans->success);
        $this->assertSame(8, $plans->plans[0]['maturityPeriod']);
        $this->assertSame(1, $plans->plans[0]['frequency']);
        $this->assertSame(3, $plans->plans[1]['maturityPeriod']);

        $refund = $gateway->agricultureFlexRefund(new AgricultureFlexRefundRequest(
            referenceTransactionId: 'tx-tk-flex-1',
            amount: 4162,
            installments: [
                new AgricultureInstallment('20170417', 1700),
                new AgricultureInstallment('20170430', 350),
                new AgricultureInstallment('20170609', 2112),
            ],
            clientIp: '1.1.1.1',
            transactionId: 'tx-tk-refund-1',
        ));
        $this->assertTrue($refund->success);
        $refundBody = (string) $this->history[4]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>Refund</TransactionType>', $refundBody);
        $this->assertStringContainsString('<ReferenceTransactionId>tx-tk-flex-1</ReferenceTransactionId>', $refundBody);
        $this->assertStringContainsString('<CustomInstallment date="20170417" amount="17.00"/>', $refundBody);
        $this->assertStringContainsString('<NumberOfInstallments>3</NumberOfInstallments>', $refundBody);
        $this->assertStringNotContainsString('<Pan>', $refundBody);
    }

    public function testAgricultureFlexRejectsMismatchedInstallmentTotal(): void
    {
        $gateway = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(AgricultureException::class);
        $gateway->agricultureFlexSale(new AgricultureFlexSaleRequest(
            amount: 9050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            installments: [
                new AgricultureInstallment('20200201', 8000),
            ],
            clientIp: '1.1.1.1',
        ));
    }

    public function testRecurringCreateQueryAndUpdate(): void
    {
        $queryXml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<SearchBatchTransactionSumResponse xmlns="http://tempuri.org/">
  <SearchBatchTransactionSumResult>
    <ResponseInfo>
      <Status>Success</Status>
      <ResponseCode>0000</ResponseCode>
      <ResponseMessage>Succeded.</ResponseMessage>
    </ResponseInfo>
    <BatchOrderId>order-recurring-1</BatchOrderId>
    <TotalAmount>20.00</TotalAmount>
    <InstallmentItemDetails>
      <InstallmentItemDetail>
        <Date>20220420</Date>
        <Amount>5.00</Amount>
        <BatchTransactionSumStatus>Success</BatchTransactionSumStatus>
        <Pan>5521010140829928</Pan>
      </InstallmentItemDetail>
      <InstallmentItemDetail>
        <Date>20140918</Date>
        <Amount>5.00</Amount>
        <BatchTransactionSumStatus>Pending</BatchTransactionSumStatus>
      </InstallmentItemDetail>
    </InstallmentItemDetails>
  </SearchBatchTransactionSumResult>
</SearchBatchTransactionSumResponse>
XML;
        $updateXml = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<EditMerchantBatchTransactionSumResponse xmlns="http://tempuri.org/">
  <EditMerchantBatchTransactionSumResult>
    <ResponseInfo>
      <Status>Success</Status>
      <ResponseCode>0000</ResponseCode>
      <ResponseMessage>Succeded.</ResponseMessage>
    </ResponseInfo>
    <BatchOrderId>order-recurring-1</BatchOrderId>
    <NewPanInformation>4012001037141112</NewPanInformation>
  </EditMerchantBatchTransactionSumResult>
</EditMerchantBatchTransactionSumResponse>
XML;
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-recurring-1')),
            new Response(200, [], $queryXml),
            new Response(200, [], $updateXml),
        ], ['allow_non_secure' => true]);

        $created = $gateway->createRecurring(new RecurringRequest(
            amount: 2000,
            card: new Card('5521010140829928', '12', '2029', '000'),
            frequencyType: 'Day',
            frequency: 15,
            installmentCount: 4,
            triggerDate: '20140128',
            clientIp: '1.1.1.1',
            order: new Order('order-recurring-1'),
            customerNumber: '123654789',
            customerName: 'Test User',
            transactionId: 'tx-recurring-1',
            endDate: '20140428',
        ));
        $this->assertTrue($created->success);

        $saleBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>Sale</TransactionType>', $saleBody);
        $this->assertStringContainsString('<IsRecurring>true</IsRecurring>', $saleBody);
        $this->assertStringContainsString('<RecurringFrequencyType>Day</RecurringFrequencyType>', $saleBody);
        $this->assertStringContainsString('<RecurringFrequency>15</RecurringFrequency>', $saleBody);
        $this->assertStringContainsString('<TriggerDate>20140128</TriggerDate>', $saleBody);
        $this->assertStringContainsString('<RecurringInstallmentCount>4</RecurringInstallmentCount>', $saleBody);
        $this->assertStringContainsString('<RecurringEndDate>20140428</RecurringEndDate>', $saleBody);
        $this->assertStringContainsString('<OrderId>order-recurring-1</OrderId>', $saleBody);

        $query = $gateway->queryRecurring(new RecurringQueryRequest('order-recurring-1'));
        $this->assertTrue($query->success);
        $this->assertSame('order-recurring-1', $query->batchOrderId);
        $this->assertSame(2000, $query->totalAmount);
        $this->assertCount(2, $query->items);
        $this->assertSame('Success', $query->items[0]['BatchTransactionSumStatus']);
        $this->assertArrayNotHasKey('Pan', $query->items[0]);

        $queryBody = (string) $this->history[1]['request']->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/SearchBatchTransactionSum.aspx',
            (string) $this->history[1]['request']->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<BatchTransactionSumDetailRequest>', $queryBody);
        $this->assertStringContainsString('<BatchOrderId>order-recurring-1</BatchOrderId>', $queryBody);

        $updated = $gateway->updateRecurring(new RecurringUpdateRequest(
            batchOrderId: 'order-recurring-1',
            newExpiry: '202912',
            newPan: '4012001037141112',
            status: 'Pending',
        ));
        $this->assertTrue($updated->success);
        $this->assertSame('order-recurring-1', $updated->batchOrderId);
        $this->assertArrayNotHasKey('NewPanInformation', $updated->raw);

        $updateBody = (string) $this->history[2]['request']->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditMerchantBatchTransactionSum.aspx',
            (string) $this->history[2]['request']->getUri(),
        );
        $this->assertStringContainsString('<HasNewPanInformation>true</HasNewPanInformation>', $updateBody);
        $this->assertStringContainsString('<NewExpiryInformation>202912</NewExpiryInformation>', $updateBody);
        $this->assertStringContainsString('<TransactionSumStatus>Pending</TransactionSumStatus>', $updateBody);
    }

    public function testRecurringRequiresOrderIdAndValidFrequency(): void
    {
        $gateway = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(RecurringException::class);
        $gateway->createRecurring(new RecurringRequest(
            amount: 2000,
            card: new Card('5521010140829928', '12', '2029', '000'),
            frequencyType: 'Day',
            frequency: 15,
            installmentCount: 4,
            triggerDate: '20140128',
            clientIp: '1.1.1.1',
        ));
    }

    public function testSubMerchantFieldsAreSentOnVposAndEnrollment(): void
    {
        $enrollXml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<IPaySecure>
  <Message ID="enroll-sub">
    <VERes>
      <Status>Y</Status>
      <PaReq>pareq-token</PaReq>
      <ACSUrl>https://acs.example/start</ACSUrl>
      <TermUrl>https://3dsecuretest.vakifbank.com.tr/MPIAPI/MPI_PARes.aspx</TermUrl>
      <MD>md-token</MD>
    </VERes>
  </Message>
  <VerifyEnrollmentRequestId>enroll-sub</VerifyEnrollmentRequestId>
  <MessageErrorCode>200</MessageErrorCode>
</IPaySecure>
XML;
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-sub-1')),
            new Response(200, ['Content-Type' => 'application/xml'], $enrollXml),
        ], [
            'allow_non_secure' => true,
            'merchant_type' => 2,
            'sub_merchant_id' => '000000000000002',
        ]);

        $gateway->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-sub-1',
        ));
        $saleBody = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<MerchantType>2</MerchantType>', $saleBody);
        $this->assertStringContainsString('<HostSubMerchantId>000000000000002</HostSubMerchantId>', $saleBody);

        $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            verifyEnrollmentRequestId: 'enroll-sub',
            isRecurring: true,
            recurringFrequency: 15,
            recurringEndDate: '20271231',
            recurringFrequencyType: 'Day',
            recurringInstallmentCount: 4,
            recurringTriggerDate: '20270128',
        ));
        parse_str((string) $this->history[1]['request']->getBody(), $payload);
        $this->assertSame('2', $payload['MerchantType']);
        $this->assertSame('000000000000002', $payload['SubMerchantId']);
        $this->assertSame('true', $payload['IsRecurring']);
        $this->assertSame('15', $payload['RecurringFrequency']);
        $this->assertSame('Day', $payload['RecurringFrequencyType']);
        $this->assertSame('4', $payload['RecurringInstallmentCount']);
        $this->assertSame('20270128', $payload['TriggerDate']);
        $this->assertSame('20271231', $payload['RecurringEndDate']);
    }

    public function testRecurringEnrollmentRequiresFrequencyType(): void
    {
        $gateway = $this->gateway([]);
        $this->expectException(VerificationException::class);
        $gateway->createThreeDForm(new ThreeDFormRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            successUrl: 'https://merchant.example/ok',
            failureUrl: 'https://merchant.example/fail',
            isRecurring: true,
            recurringFrequency: 15,
            recurringEndDate: '20271231',
        ));
    }

    public function testSubMerchantTypeTwoRequiresSubMerchantId(): void
    {
        $gateway = $this->gateway([], [
            'allow_non_secure' => true,
            'merchant_type' => 2,
        ]);
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
        ));
    }

    public function testPanCodeSaleRejectsCardDetails(): void
    {
        $gateway = $this->gateway([]);
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 1050,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            panCode: '112314AASDFSAASDASDFA234',
            customerNumber: '1001',
        ));
    }

    public function testUpdateCustomerSendsEditCustomerXml(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml('EditCustomerResponse', 'müşteri1')),
        ]);

        $response = $gateway->updateCustomer(new CreateCustomerRequest(
            customerNumber: 'müşteri1',
            name: 'Serdar Metin',
            email: 'vpos724@vakifbank.com.tr',
            phone: '902124443322',
            mobilePhone: '905854443322',
            fatherName: 'Baba Adı',
            address: 'Vakıfbank',
            cityName: 'İstanbul',
            townName: 'Türkiye',
        ));

        $this->assertTrue($response->success);
        $this->assertFalse($response->alreadyExists);
        $this->assertSame('müşteri1', $response->customerNumber);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditCustomer.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<EditCustomerRequest>', $body);
        $this->assertStringContainsString('<CustomerNumber>müşteri1</CustomerNumber>', $body);
        $this->assertStringContainsString('<Name>Serdar Metin</Name>', $body);
        $this->assertStringContainsString('<FatherName>Baba Adı</FatherName>', $body);
        $this->assertStringContainsString('<EmailAddress>vpos724@vakifbank.com.tr</EmailAddress>', $body);
    }

    public function testUpdateCustomerFailsWhenRecordIsMissing(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml(
                'EditCustomerResponse',
                'missing',
                'Error',
                '9109',
                'Kayıt Bulunamadı',
            )),
        ]);

        $this->expectException(TokenizationException::class);
        $gateway->updateCustomer(new CreateCustomerRequest('missing', 'Test User'));
    }

    public function testUpdateCardSendsEditCustomerPanXml(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->uiXml(
                'EditCustomerPanResponse',
                'müşteri1',
                panCode: '112314AASDFSAASDASDFA234',
            )),
        ]);

        $response = $gateway->updateCard(new UpdateCardRequest(
            'müşteri1',
            '112314AASDFSAASDASDFA234',
            new Card('5521010140829928', '11', '2020', holderName: 'Test User'),
        ));

        $this->assertTrue($response->success);
        $this->assertSame('112314AASDFSAASDASDFA234', $response->panCode);
        $this->assertArrayNotHasKey('Pan', $response->raw);

        $request = $this->history[0]['request'];
        $body = (string) $request->getBody();
        $this->assertSame(
            'https://onlineodemetest.vakifbank.com.tr:4443/UIService/EditCustomerPan.aspx',
            (string) $request->getUri(),
        );
        $this->assertStringStartsWith('prmstr=<EditCustomerPanRequest>', $body);
        $this->assertStringContainsString('<PanCode>112314AASDFSAASDASDFA234</PanCode>', $body);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $body);
        $this->assertStringContainsString('<ExpireDate>202011</ExpireDate>', $body);
        $this->assertStringContainsString('<CardHolderName>Test User</CardHolderName>', $body);
    }

    public function testSurchargeSaleSendsMinorUnitAmount(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], $this->vposXml('Sale', 'tx-surcharge-1', surchargeAmount: '1.24')),
        ], ['allow_non_secure' => true]);

        $response = $gateway->pay(new PaymentRequest(
            amount: 199,
            currency: 'TRY',
            card: new Card('5521010140829928', '12', '2029', '000'),
            order: new Order('SurchargeSatış'),
            clientIp: '1.1.1.1',
            transactionId: 'tx-surcharge-1',
            surchargeAmount: 124,
        ));

        $this->assertTrue($response->success);
        $this->assertSame(124, $response->surchargeAmount);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>Sale</TransactionType>', $body);
        $this->assertStringContainsString('<CurrencyAmount>1.99</CurrencyAmount>', $body);
        $this->assertStringContainsString('<SurchargeAmount>124</SurchargeAmount>', $body);
        $this->assertStringContainsString('<OrderId>SurchargeSatış</OrderId>', $body);
    }

    public function testSurchargeAmountMustBeGreaterThanZero(): void
    {
        $gateway = $this->gateway([], ['allow_non_secure' => true]);
        $this->expectException(PaymentException::class);
        $gateway->pay(new PaymentRequest(
            amount: 199,
            card: new Card('5521010140829928', '12', '2029', '000'),
            clientIp: '1.1.1.1',
            surchargeAmount: 0,
        ));
    }

    public function testCampaignSearchParsesCampaignList(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>CampaignSearch</TransactionType>
  <TransactionId>tx-campaign-1</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <InstallmentTable/>
  <MerchantCampaignResult>
    <HostResponseCode>000</HostResponseCode>
    <HostResponseMessage>Query successful</HostResponseMessage>
    <CampaignInfos>
      <CampaignInfo>
        <CampaignDescription>ARTI 2 TAKSİT VE 3 AY ERTELEME</CampaignDescription>
      </CampaignInfo>
    </CampaignInfos>
  </MerchantCampaignResult>
</VposResponse>
XML),
        ]);

        $response = $gateway->queryCampaigns(new CampaignQueryRequest('tx-campaign-1'));

        $this->assertTrue($response->success);
        $this->assertSame('tx-campaign-1', $response->transactionId);
        $this->assertSame('000', $response->hostResponseCode);
        $this->assertCount(1, $response->campaigns);
        $this->assertSame('ARTI 2 TAKSİT VE 3 AY ERTELEME', $response->campaigns[0]->description);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>CampaignSearch</TransactionType>', $body);
        $this->assertStringContainsString('<TransactionId>tx-campaign-1</TransactionId>', $body);
        $this->assertStringNotContainsString('<Pan>', $body);
    }

    public function testCampaignSearchFailureThrows(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], <<<XML
<VposResponse>
  <TransactionType>CampaignSearch</TransactionType>
  <TransactionId>tx-campaign-fail</TransactionId>
  <ResultCode>0001</ResultCode>
  <ResultDetail>HATA</ResultDetail>
</VposResponse>
XML),
        ]);

        $this->expectException(CampaignException::class);
        $gateway->queryCampaigns();
    }

    public function testCardTestSendsCardFieldsAndStripsPan(): void
    {
        $gateway = $this->gateway([
            new Response(200, [], <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>CardTest</TransactionType>
  <TransactionId>tx-cardtest-1</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <AuthCode>11234</AuthCode>
  <Rrn>201101240006</Rrn>
  <CurrencyAmount>1.01</CurrencyAmount>
  <CurrencyCode>949</CurrencyCode>
  <Pan>5521010140829928</Pan>
  <Cvv>000</Cvv>
</VposResponse>
XML),
        ]);

        $response = $gateway->verifyCard(new CardVerificationRequest(
            new Card('5521010140829928', '12', '2029', '000'),
            '1.1.1.1',
            'tx-cardtest-1',
        ));

        $this->assertTrue($response->success);
        $this->assertSame('tx-cardtest-1', $response->transactionId);
        $this->assertSame(101, $response->amount);
        $this->assertSame('TRY', $response->currency);
        $this->assertArrayNotHasKey('Pan', $response->raw);
        $this->assertArrayNotHasKey('Cvv', $response->raw);

        $body = (string) $this->history[0]['request']->getBody();
        $this->assertStringContainsString('<TransactionType>CardTest</TransactionType>', $body);
        $this->assertStringContainsString('<Pan>5521010140829928</Pan>', $body);
        $this->assertStringContainsString('<Cvv>000</Cvv>', $body);
        $this->assertStringContainsString('<Expiry>202912</Expiry>', $body);
        $this->assertStringContainsString('<ClientIp>1.1.1.1</ClientIp>', $body);
        $this->assertStringNotContainsString('<CurrencyAmount>', $body);
    }

    public function testCardTestRequiresCvv(): void
    {
        $gateway = $this->gateway([]);
        $this->expectException(CardVerificationException::class);
        $gateway->verifyCard(new CardVerificationRequest(
            new Card('5521010140829928', '12', '2029'),
            '1.1.1.1',
        ));
    }

    public function testPaymentClientExposesNewVakifbankMethods(): void
    {
        $client = PaymentClient::vakifbank($this->config(), [
            'guzzle' => $this->guzzle([
                new Response(200, [], $this->uiXml('EditCustomerResponse', '1001')),
            ]),
        ]);

        $response = $client->updateCustomer(new CreateCustomerRequest('1001', 'Test User'));
        $this->assertTrue($response->success);
        $this->assertTrue($client->gateway() instanceof \OmniPayment\Contracts\SupportsCardVerification);
        $this->assertTrue($client->gateway() instanceof \OmniPayment\Contracts\SupportsCampaignQuery);
    }

    /**
     * @param list<Response> $responses
     * @param array<string, mixed> $config
     */
    private function gateway(array $responses, array $config = []): VakifbankPayflexGateway
    {
        return new VakifbankPayflexGateway($config + $this->config(), [
            'guzzle' => $this->guzzle($responses),
        ]);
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

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'merchant_id' => '000100000013506',
            'password' => '123456',
            'terminal_no' => 'VP000579',
            'test_mode' => true,
        ];
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function callbackPayload(array $overrides = []): array
    {
        $payload = array_merge([
            'MerchantId' => '000100000013506',
            'Status' => 'Y',
            'MdStatus' => '1',
            'Eci' => '05',
            'Cavv' => 'cavv-token',
            'VerifyEnrollmentRequestId' => 'enroll-1',
            'PurchCurrency' => '949',
            'PurchAmount' => '1.09',
            'Pan' => '4938410157705591',
        ], $overrides);

        $payload['Hash'] = (new PayFlexHash('000100000013506', '123456'))->generate($payload);

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function verifyRequest(array $payload): VerifyRequest
    {
        return new VerifyRequest(
            payload: $payload,
            verifyEnrollmentRequestId: 'enroll-1',
            amount: 109,
            currency: 'TRY',
        );
    }

    private function uiXml(
        string $root,
        string $customerNumber,
        string $status = 'Success',
        string $code = '0000',
        string $message = 'Succeeded.',
        ?string $panCode = null,
    ): string {
        $pan = $panCode !== null ? "  <PanCode>{$panCode}</PanCode>\n" : '';

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<{$root}>
  <ResponseInfo>
    <Status>{$status}</Status>
    <ResponseCode>{$code}</ResponseCode>
    <ResponseMessage>{$message}</ResponseMessage>
  </ResponseInfo>
  <HostMerchantId>000100000013506</HostMerchantId>
  <CustomerNumber>{$customerNumber}</CustomerNumber>
{$pan}</{$root}>
XML;
    }

    private function vposXml(
        string $type,
        string $transactionId,
        ?string $installment = null,
        ?string $vftAmount = null,
        ?string $surchargeAmount = null,
    ): string {
        $installmentXml = $installment !== null ? "  <NumberOfInstallments>{$installment}</NumberOfInstallments>\n" : '';
        $vftXml = $vftAmount !== null ? "  <VftAmount>{$vftAmount}</VftAmount>\n" : '';
        $surchargeXml = $surchargeAmount !== null ? "  <SurchargeAmount>{$surchargeAmount}</SurchargeAmount>\n" : '';

        return <<<XML
<VposResponse>
  <MerchantId>000100000013506</MerchantId>
  <TransactionType>{$type}</TransactionType>
  <TransactionId>{$transactionId}</TransactionId>
  <ResultCode>0000</ResultCode>
  <ResultDetail>İŞLEM BAŞARILI</ResultDetail>
  <AuthCode>11234</AuthCode>
  <Rrn>201101240006</Rrn>
  <CurrencyAmount>10.50</CurrencyAmount>
  <CurrencyCode>949</CurrencyCode>
{$installmentXml}{$vftXml}{$surchargeXml}</VposResponse>
XML;
    }
}
