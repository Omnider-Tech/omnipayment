<?php

declare(strict_types=1);

namespace OmniPayment\Tests\NestPay;

use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\AlternatifbankNestpay\AlternatifbankNestpayGateway;
use OmniPayment\Gateways\AnadolubankNestpay\AnadolubankNestpayGateway;
use OmniPayment\Gateways\HalkbankNestpay\HalkbankNestpayGateway;
use OmniPayment\Gateways\IngbankNestpay\IngbankNestpayGateway;
use OmniPayment\Gateways\IsbankNestpay\IsbankNestpayGateway;
use OmniPayment\Gateways\NestPay\NestPayGateway;
use OmniPayment\Gateways\QnbNestpay\QnbNestpayGateway;
use OmniPayment\Gateways\SekerbankNestpay\SekerbankNestpayGateway;
use OmniPayment\Gateways\TebNestpay\TebNestpayGateway;
use OmniPayment\Gateways\TurkiyefinansNestpay\TurkiyefinansNestpayGateway;
use OmniPayment\Gateways\ZiraatNestpay\ZiraatNestpayGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NestPayBanksTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<NestPayGateway>, 1: string, 2: string, 3: string}>
     */
    public static function banks(): array
    {
        return [
            'akbank_nestpay' => [AkbankNestpayGateway::class, 'akbank_nestpay', 'https://www.sanalakpos.com/fim/est3Dgate', 'https://www.sanalakpos.com/fim/api'],
            'isbank_nestpay' => [IsbankNestpayGateway::class, 'isbank_nestpay', 'https://sanalpos.isbank.com.tr/fim/est3Dgate', 'https://sanalpos.isbank.com.tr/fim/api'],
            'halkbank_nestpay' => [HalkbankNestpayGateway::class, 'halkbank_nestpay', 'https://sanalpos.halkbank.com.tr/fim/est3Dgate', 'https://sanalpos.halkbank.com.tr/fim/api'],
            'ziraat_nestpay' => [ZiraatNestpayGateway::class, 'ziraat_nestpay', 'https://sanalpos2.ziraatbank.com.tr/fim/est3Dgate', 'https://sanalpos2.ziraatbank.com.tr/fim/api'],
            'teb_nestpay' => [TebNestpayGateway::class, 'teb_nestpay', 'https://sanalpos.teb.com.tr/fim/est3Dgate', 'https://sanalpos.teb.com.tr/fim/api'],
            'qnb_nestpay' => [QnbNestpayGateway::class, 'qnb_nestpay', 'https://www.fbwebpos.com/fim/est3Dgate', 'https://www.fbwebpos.com/fim/api'],
            'ingbank_nestpay' => [IngbankNestpayGateway::class, 'ingbank_nestpay', 'https://sanalpos.ingbank.com.tr/fim/est3Dgate', 'https://sanalpos.ingbank.com.tr/fim/api'],
            'sekerbank_nestpay' => [SekerbankNestpayGateway::class, 'sekerbank_nestpay', 'https://sanalpos.sekerbank.com.tr/fim/est3Dgate', 'https://sanalpos.sekerbank.com.tr/fim/api'],
            'anadolubank_nestpay' => [AnadolubankNestpayGateway::class, 'anadolubank_nestpay', 'https://anadolusanalpos.est.com.tr/fim/est3Dgate', 'https://anadolusanalpos.est.com.tr/fim/api'],
            'alternatifbank_nestpay' => [AlternatifbankNestpayGateway::class, 'alternatifbank_nestpay', 'https://sanalpos.alternatifbank.com.tr/fim/est3Dgate', 'https://sanalpos.alternatifbank.com.tr/fim/api'],
            'turkiyefinans_nestpay' => [TurkiyefinansNestpayGateway::class, 'turkiyefinans_nestpay', 'https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate', 'https://sanalpos.turkiyefinans.com.tr/fim/api'],
        ];
    }

    /**
     * @param class-string<NestPayGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankUsesSharedNestPayClass(string $class, string $name, string $payment, string $api): void
    {
        $gateway = new $class($this->config(['test_mode' => false]));

        $this->assertInstanceOf(NestPayGateway::class, $gateway);
        $this->assertSame($name, $gateway->name());
        $this->assertSame($payment, $this->endpointsOf($gateway)['payment']);
        $this->assertSame($api, $this->endpointsOf($gateway)['api']);
        $this->assertSame($name, PaymentClient::make($name, $this->config())->gateway()->name());
    }

    /**
     * @param class-string<NestPayGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankTestModeUsesSharedPaytenEndpoint(string $class, string $name, string $payment, string $api): void
    {
        $gateway = new $class($this->config());
        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame($name, $gateway->name());
        $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/est3Dgate', $form->action);
        $this->assertSame('3d_pay_hosting', $form->fields['storetype']);
        $this->assertArrayNotHasKey('store_key', $form->fields);
        $this->assertNotSame('', $payment);
        $this->assertNotSame('', $api);
    }

    public function testFinansbankAliasUsesQnbNestpayGateway(): void
    {
        $this->assertSame('qnb_nestpay', PaymentClient::make('finansbank_nestpay', $this->config())->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::finansbankNestpay($this->config())->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::qnbNestpay($this->config())->gateway()->name());
        $this->assertSame('isbank_nestpay', PaymentClient::isbankNestpay($this->config())->gateway()->name());
        $this->assertSame('halkbank_nestpay', PaymentClient::halkbankNestpay($this->config())->gateway()->name());
        $this->assertSame('ziraat_nestpay', PaymentClient::ziraatNestpay($this->config())->gateway()->name());
        $this->assertSame('teb_nestpay', PaymentClient::tebNestpay($this->config())->gateway()->name());
        $this->assertSame('ingbank_nestpay', PaymentClient::ingbankNestpay($this->config())->gateway()->name());
        $this->assertSame('sekerbank_nestpay', PaymentClient::sekerbankNestpay($this->config())->gateway()->name());
        $this->assertSame('anadolubank_nestpay', PaymentClient::anadolubankNestpay($this->config())->gateway()->name());
        $this->assertSame('alternatifbank_nestpay', PaymentClient::alternatifbankNestpay($this->config())->gateway()->name());
        $this->assertSame('turkiyefinans_nestpay', PaymentClient::turkiyefinansNestpay($this->config())->gateway()->name());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(NestPayGateway $gateway): array
    {
        $property = new \ReflectionProperty(NestPayGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }
}
