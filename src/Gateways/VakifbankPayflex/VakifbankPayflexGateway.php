<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifbankPayflex;

use OmniPayment\Contracts\SupportsAgriculture;
use OmniPayment\Contracts\SupportsCampaignQuery;
use OmniPayment\Contracts\SupportsCardDeletion;
use OmniPayment\Contracts\SupportsCardList;
use OmniPayment\Contracts\SupportsCardVerification;
use OmniPayment\Contracts\SupportsInstallmentQuery;
use OmniPayment\Contracts\SupportsPoints;
use OmniPayment\Contracts\SupportsSettlementQuery;
use OmniPayment\Contracts\SupportsTokenization;
use OmniPayment\Gateways\PayFlex\PayFlexGateway;

final class VakifbankPayflexGateway extends PayFlexGateway implements
    SupportsTokenization,
    SupportsCardDeletion,
    SupportsCardList,
    SupportsInstallmentQuery,
    SupportsSettlementQuery,
    SupportsPoints,
    SupportsAgriculture,
    SupportsCardVerification,
    SupportsCampaignQuery
{
    /**
     * @param array<string, mixed> $config
     * @param array{timeout?: float, guzzle?: \GuzzleHttp\Client} $options
     */
    public function __construct(array $config, array $options = [])
    {
        parent::__construct($config, $options, 'vakifbank', 'vakifbank');
    }
}
