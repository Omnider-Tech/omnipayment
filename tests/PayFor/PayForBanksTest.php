<?php

declare(strict_types=1);

namespace OmniPayment\Tests\PayFor;

use OmniPayment\Gateways\EnparaPayfor\EnparaPayforGateway;
use OmniPayment\Gateways\PayFor\PayForGateway;
use OmniPayment\Gateways\QnbPayfor\QnbPayforGateway;
use OmniPayment\Gateways\ZiraatKatilimPayfor\ZiraatKatilimPayforGateway;
use OmniPayment\Models\Order;
use OmniPayment\Models\Request\PaymentFormRequest;
use OmniPayment\PaymentClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayForBanksTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<PayForGateway>, 1: string, 2: string, 3: string, 4: string, 5: string}>
     */
    public static function banks(): array
    {
        return [
            'qnb_payfor' => [
                QnbPayforGateway::class,
                'qnb_payfor',
                'https://vpostest.qnb.com.tr/Gateway/3DHost.aspx',
                'https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx',
                'https://vpos.qnb.com.tr/Gateway/3DHost.aspx',
                'https://vpos.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
            'enpara_payfor' => [
                EnparaPayforGateway::class,
                'enpara_payfor',
                'https://vpostest.qnb.com.tr/Gateway/3DHost.aspx',
                'https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx',
                'https://vpos.qnb.com.tr/Gateway/3DHost.aspx',
                'https://vpos.qnb.com.tr/Gateway/XMLGate.aspx',
            ],
            'ziraat_katilim_payfor' => [
                ZiraatKatilimPayforGateway::class,
                'ziraat_katilim_payfor',
                'https://payfortestziraatkatilim.cordisnetwork.com/Mpi/3DHost.aspx',
                'https://payfortestziraatkatilim.cordisnetwork.com/Mpi/XMLGate.aspx',
                'https://vpos.ziraatkatilim.com.tr/Mpi/3Dhost.aspx',
                'https://vpos.ziraatkatilim.com.tr/Mpi/XMLGate.aspx',
            ],
        ];
    }

    /**
     * @param class-string<PayForGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankUsesSharedPayForClass(
        string $class,
        string $name,
        string $testPayment,
        string $testApi,
        string $livePayment,
        string $liveApi,
    ): void {
        $testGateway = new $class($this->config());
        $liveGateway = new $class($this->config(['test_mode' => false]));

        $this->assertInstanceOf(PayForGateway::class, $testGateway);
        $this->assertSame($name, $testGateway->name());
        $this->assertSame($testPayment, $this->endpointsOf($testGateway)['payment']);
        $this->assertSame($testApi, $this->endpointsOf($testGateway)['api']);
        $this->assertSame((string) preg_replace('#/3DHost\.aspx$#i', '/Default.aspx', $testPayment), $this->endpointsOf($testGateway)['gateway_3d']);
        $this->assertSame($livePayment, $this->endpointsOf($liveGateway)['payment']);
        $this->assertSame($liveApi, $this->endpointsOf($liveGateway)['api']);
        $this->assertSame((string) preg_replace('#/3DHost\.aspx$#i', '/Default.aspx', $livePayment), $this->endpointsOf($liveGateway)['gateway_3d']);
        $this->assertSame($name, PaymentClient::make($name, $this->config())->gateway()->name());
    }

    /**
     * @param class-string<PayForGateway> $class
     */
    #[DataProvider('banks')]
    public function testBankBuildsHostedForm(
        string $class,
        string $name,
        string $testPayment,
        string $testApi,
        string $livePayment,
        string $liveApi,
    ): void {
        $gateway = new $class($this->config());
        $form = $gateway->createPaymentForm(new PaymentFormRequest(
            amount: 1000,
            order: new Order('SIP-1'),
            successUrl: 'https://www.store.com/success',
            errorUrl: 'https://www.store.com/fail',
        ));

        $this->assertSame($name, $gateway->name());
        $this->assertSame($testPayment, $form->action);
        $this->assertSame('3DHost', $form->fields['SecureType']);
        $this->assertArrayNotHasKey('merchant_pass', $form->fields);
        $this->assertArrayNotHasKey('UserPass', $form->fields);
        $this->assertNotSame('', $testApi);
        $this->assertNotSame('', $livePayment);
        $this->assertNotSame('', $liveApi);
    }

    public function testFinansbankAliasUsesQnbPayforGateway(): void
    {
        $this->assertSame('qnb_payfor', PaymentClient::make('finansbank_payfor', $this->config())->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::finansbankPayfor($this->config())->gateway()->name());
        $this->assertSame('qnb_payfor', PaymentClient::qnbPayfor($this->config())->gateway()->name());
        $this->assertSame('enpara_payfor', PaymentClient::enparaPayfor($this->config())->gateway()->name());
        $this->assertSame('ziraat_katilim_payfor', PaymentClient::ziraatKatilimPayfor($this->config())->gateway()->name());
        $this->assertSame('qnb_nestpay', PaymentClient::qnbNestpay([
            'client_id' => '100200300',
            'store_key' => 'test-store-key',
            'test_mode' => true,
        ])->gateway()->name());
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return $overrides + [
            'merchant_id' => '085300000009704',
            'user_code' => 'api-user',
            'merchant_pass' => 'test-merchant-pass',
            'test_mode' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function endpointsOf(PayForGateway $gateway): array
    {
        $property = new \ReflectionProperty(PayForGateway::class, 'endpoints');

        /** @var array<string, string> $endpoints */
        $endpoints = $property->getValue($gateway);

        return $endpoints;
    }
}
