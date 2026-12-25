<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Responses;

use OmniPayment\Models\Campaign;
use OmniPayment\Models\Response\CampaignQueryResponse;

final class CampaignResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function fromSearch(array $raw): CampaignQueryResponse
    {
        $result = isset($raw['MerchantCampaignResult']) && is_array($raw['MerchantCampaignResult'])
            ? $raw['MerchantCampaignResult']
            : [];

        return new CampaignQueryResponse(
            success: (($raw['ResultCode'] ?? '') === '0000'),
            campaigns: self::campaigns($result),
            transactionId: self::stringOrNull($raw['TransactionId'] ?? null),
            hostResponseCode: self::stringOrNull($result['HostResponseCode'] ?? null),
            hostResponseMessage: self::stringOrNull($result['HostResponseMessage'] ?? null),
            resultCode: self::stringOrNull($raw['ResultCode'] ?? null),
            resultDetail: self::stringOrNull($raw['ResultDetail'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $result
     * @return list<Campaign>
     */
    private static function campaigns(array $result): array
    {
        $wrapper = $result['CampaignInfos']['CampaignInfo'] ?? $result['CampaignInfos'] ?? [];
        if (!is_array($wrapper) || $wrapper === []) {
            return [];
        }

        if (isset($wrapper['CampaignDescription']) || array_is_list($wrapper) === false) {
            $wrapper = [$wrapper];
        }

        $campaigns = [];
        foreach ($wrapper as $item) {
            if (!is_array($item)) {
                continue;
            }

            $description = self::stringOrNull($item['CampaignDescription'] ?? null);
            if ($description === null) {
                continue;
            }

            $campaigns[] = new Campaign($description);
        }

        return $campaigns;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (string) $value;
    }
}
