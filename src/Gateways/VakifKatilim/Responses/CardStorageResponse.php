<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\VakifKatilim\Responses;

use OmniPayment\Gateways\VakifKatilim\Support\VakifKatilimXml;
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\StoredCard;

final class CardStorageResponse
{
    /**
     * @param array<string, mixed> $raw
     */
    public static function tokenize(array $raw, string $customerNumber): TokenizeResponse
    {
        $raw = self::withoutSensitive($raw);
        $code = VakifKatilimXml::responseCode($raw);
        $guid = VakifKatilimXml::stringOrNull($raw['CardGuid'] ?? null);

        return new TokenizeResponse(
            success: $code === '00' && $guid !== null,
            customerNumber: $customerNumber,
            panCode: $guid,
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function delete(array $raw, string $customerNumber, string $cardGuid): DeleteCardResponse
    {
        $raw = self::withoutSensitive($raw);
        $code = VakifKatilimXml::responseCode($raw);

        return new DeleteCardResponse(
            success: $code === '00',
            customerNumber: $customerNumber,
            panCode: $cardGuid,
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function list(
        array $raw,
        string $customerNumber,
        int $pageIndex,
        int $pageSize,
    ): ListCardsResponse {
        $raw = self::withoutSensitive($raw);
        $code = VakifKatilimXml::responseCode($raw);
        $cards = [];
        foreach (self::cardRows($raw) as $row) {
            $cards[] = new StoredCard(
                customerNumber: $customerNumber,
                panCode: VakifKatilimXml::stringOrNull($row['CardGuid'] ?? null),
                panMasked: VakifKatilimXml::stringOrNull($row['CardNumber'] ?? null),
                expireDate: null,
                cardHolderName: VakifKatilimXml::stringOrNull($row['CardHolderName'] ?? null),
                isActive: true,
            );
        }

        return new ListCardsResponse(
            success: $code === '00' || ($code === null && $cards !== []),
            customerNumber: $customerNumber,
            cards: $cards,
            pageIndex: $pageIndex,
            pageSize: $pageSize,
            resultCode: $code,
            resultDetail: VakifKatilimXml::stringOrNull($raw['ResponseMessage'] ?? null),
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function cardRows(array $raw): array
    {
        $found = [];
        self::collect($raw, $found);

        return $found;
    }

    /**
     * @param array<string, mixed> $node
     * @param list<array<string, mixed>> $found
     */
    private static function collect(array $node, array &$found): void
    {
        if (isset($node['CardGuid']) && !is_array($node['CardGuid'])) {
            $found[] = $node;

            return;
        }

        foreach ($node as $value) {
            if (!is_array($value)) {
                continue;
            }
            if (array_is_list($value)) {
                foreach ($value as $item) {
                    if (is_array($item)) {
                        self::collect($item, $found);
                    }
                }
                continue;
            }
            self::collect($value, $found);
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function withoutSensitive(array $raw): array
    {
        unset($raw['CardCVV2'], $raw['CVV'], $raw['Cvv']);
        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = self::withoutSensitive($value);
            }
        }

        $number = $raw['CardNumber'] ?? null;
        if (is_string($number) && preg_match('/^\d{12,19}$/', $number) === 1) {
            $raw['CardNumber'] = substr($number, 0, 4) . str_repeat('*', max(0, strlen($number) - 8)) . substr($number, -4);
        }

        return $raw;
    }
}
