<?php

declare(strict_types=1);

use OmniPayment\Gateways\Akbank\AkbankGateway;
use OmniPayment\Gateways\AkbankNestpay\AkbankNestpayGateway;
use OmniPayment\Gateways\AnadolubankNestpay\AnadolubankNestpayGateway;
use OmniPayment\Gateways\HalkbankNestpay\HalkbankNestpayGateway;
use OmniPayment\Gateways\IngbankNestpay\IngbankNestpayGateway;
use OmniPayment\Gateways\IsbankNestpay\IsbankNestpayGateway;
use OmniPayment\Gateways\Multinet\MultinetGateway;
use OmniPayment\Gateways\QnbNestpay\QnbNestpayGateway;
use OmniPayment\Gateways\SekerbankNestpay\SekerbankNestpayGateway;
use OmniPayment\Gateways\Setcard\SetcardGateway;
use OmniPayment\Gateways\TebNestpay\TebNestpayGateway;
use OmniPayment\Gateways\Vakifbank\VakifbankGateway;
use OmniPayment\Gateways\ZiraatNestpay\ZiraatNestpayGateway;

return [
    'vakifbank' => VakifbankGateway::class,
    'setcard' => SetcardGateway::class,
    'multinet' => MultinetGateway::class,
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
];
