<?php

declare(strict_types=1);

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

return [
    'vakifbank' => VakifbankPayflexGateway::class,
    'ziraat_payflex' => ZiraatPayflexGateway::class,
    'isbank_payflex' => IsbankPayflexGateway::class,
    'setcard' => SetcardGateway::class,
    'multinet' => MultinetGateway::class,
    'tokenflex' => TokenFlexGateway::class,
    'metropol' => MetropolGateway::class,
    'pluxee' => PluxeeGateway::class,
    'ticket' => TicketGateway::class,
    'akbank' => AkbankGateway::class,
    'akbank_nestpay' => AkbankNestpayGateway::class,
    'isbank_nestpay' => IsbankNestpayGateway::class,
    'halkbank_nestpay' => HalkbankNestpayGateway::class,
    'ziraat_nestpay' => ZiraatNestpayGateway::class,
    'teb_nestpay' => TebNestpayGateway::class,
    'qnb_nestpay' => QnbNestpayGateway::class,
    'finansbank_nestpay' => QnbNestpayGateway::class,
    'ingbank_nestpay' => IngbankNestpayGateway::class,
    'sekerbank_nestpay' => SekerbankNestpayGateway::class,
    'anadolubank_nestpay' => AnadolubankNestpayGateway::class,
    'alternatifbank_nestpay' => AlternatifbankNestpayGateway::class,
    'turkiyefinans_nestpay' => TurkiyefinansNestpayGateway::class,
    'qnb_payfor' => QnbPayforGateway::class,
    'finansbank_payfor' => QnbPayforGateway::class,
    'enpara_payfor' => EnparaPayforGateway::class,
    'ziraat_katilim_payfor' => ZiraatKatilimPayforGateway::class,
    'garanti' => GarantiGateway::class,
    'denizbank' => DenizbankGateway::class,
    'yapikredi' => YapikrediGateway::class,
    'albaraka' => AlbarakaGateway::class,
    'kuveyt' => KuveytGateway::class,
    'vakif_katilim' => VakifKatilimGateway::class,
    'iyzico' => IyzicoGateway::class,
    'paytr' => PayTrGateway::class,
    'param' => ParamGateway::class,
    'tosla' => ToslaGateway::class,
    'sipay' => SipayGateway::class,
    'moka' => MokaGateway::class,
    'paratika' => ParatikaGateway::class,
    'paycell' => PaycellGateway::class,
];
