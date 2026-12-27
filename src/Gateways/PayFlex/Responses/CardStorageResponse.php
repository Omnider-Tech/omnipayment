<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\PayFlex\Responses;

use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Models\Response\CustomerResponse;
use OmniPayment\Models\Response\DeleteCardResponse;
use OmniPayment\Models\Response\ListCardsResponse;
use OmniPayment\Models\Response\TokenizeResponse;
use OmniPayment\Models\StoredCard;

final class CardStorageResponse
{
    /** @var list<string> */
    private const CUSTOMER_EXISTS = ['9595', '9110'];

    /**
     * @param array<string, mixed> $raw
     */
    public static function customer(array $raw, string $customerNumber): CustomerResponse
    {
        $raw = self::withoutPan($raw);
        [$success, $code, $detail] = self::status($raw);
        $alreadyExists = in_array($code, self::CUSTOMER_EXISTS, true);

        return new CustomerResponse(
            success: $success || $alreadyExists,
            customerNumber: self::string($raw['CustomerNumber'] ?? $customerNumber),
            alreadyExists: $alreadyExists,
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function updatedCustomer(array $raw, string $customerNumber): CustomerResponse
    {
        $raw = self::withoutPan($raw);
        [$success, $code, $detail] = self::status($raw);

        return new CustomerResponse(
            success: $success,
            customerNumber: self::string($raw['CustomerNumber'] ?? $customerNumber),
            alreadyExists: false,
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function tokenize(array $raw, string $customerNumber): TokenizeResponse
    {
        $raw = self::withoutPan($raw);
        [$success, $code, $detail] = self::status($raw);
        $panCode = self::nullable($raw['PanCode'] ?? null);

        return new TokenizeResponse(
            success: $success && $panCode !== null,
            customerNumber: self::string($raw['CustomerNumber'] ?? $customerNumber),
            panCode: $panCode,
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function delete(array $raw, string $customerNumber, string $panCode): DeleteCardResponse
    {
        $raw = self::withoutPan($raw);
        [$success, $code, $detail] = self::status($raw);

        return new DeleteCardResponse(
            success: $success,
            customerNumber: self::string($raw['CustomerNumber'] ?? $customerNumber),
            panCode: self::string($raw['PanCode'] ?? $panCode),
            resultCode: $code,
            resultDetail: $detail,
            raw: $raw,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function list(array $raw, string $customerNumber, int $pageIndex, int $pageSize): ListCardsResponse
    {
        $payload = self::unwrapSoap($raw);
        $payload = self::withoutSensitive($payload);
        [$success, $code, $detail] = self::status($payload);
        $cards = [];

        foreach (self::panList($payload) as $item) {
            $item = self::withoutSensitive($item);
            $cards[] = new StoredCard(
                customerNumber: self::string($item['CustomerNumber'] ?? $customerNumber),
                panCode: self::nullable($item['PanCode'] ?? null),
                panMasked: self::nullable($item['PanMasked'] ?? null),
                expireDate: self::nullable($item['ExpireDate'] ?? null),
                cardHolderName: self::nullable($item['CardHolderName'] ?? null),
                isActive: self::boolValue($item['IsActive'] ?? false),
                customerPanId: self::intOrNull($item['CustomerPanId'] ?? null),
                customerId: self::intOrNull($item['CustomerId'] ?? null),
            );
        }

        if ($code === null && $detail === null && $cards !== []) {
            $success = true;
        }

        return new ListCardsResponse(
            success: $success,
            customerNumber: $customerNumber,
            cards: $cards,
            pageIndex: $pageIndex,
            pageSize: $pageSize,
            resultCode: $code,
            resultDetail: $detail,
            raw: $payload,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function unwrapSoap(array $raw): array
    {
        $body = isset($raw['Body']) && is_array($raw['Body']) ? $raw['Body'] : $raw;
        if (isset($body['Fault']) && is_array($body['Fault'])) {
            $fault = $body['Fault'];
            $message = self::nullable($fault['faultstring'] ?? $fault['Reason'] ?? null) ?: 'PayFlex SearchCustomerPan SOAP fault.';
            throw new TokenizationException($message, $body);
        }

        $response = isset($body['SearchCustomerPanResponse']) && is_array($body['SearchCustomerPanResponse'])
            ? $body['SearchCustomerPanResponse']
            : $body;

        return isset($response['SearchCustomerPanResult']) && is_array($response['SearchCustomerPanResult'])
            ? $response['SearchCustomerPanResult']
            : $response;
    }

    /**
     * @param array<string, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function panList(array $raw): array
    {
        $wrapper = $raw['CustomerPans']['CustomerPanInfo'] ?? $raw['CustomerPans'] ?? [];
        if (!is_array($wrapper) || $wrapper === []) {
            return [];
        }

        if (isset($wrapper['PanCode']) || isset($wrapper['PanMasked']) || isset($wrapper['CustomerPanId'])) {
            return [$wrapper];
        }

        $list = [];
        foreach ($wrapper as $item) {
            if (is_array($item)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{0: bool, 1: ?string, 2: ?string}
     */
    private static function status(array $raw): array
    {
        $info = isset($raw['ResponseInfo']) && is_array($raw['ResponseInfo']) ? $raw['ResponseInfo'] : $raw;
        $code = self::nullable($info['ResponseCode'] ?? $raw['ResponseCode'] ?? null);
        $status = self::nullable($info['Status'] ?? $raw['Status'] ?? null);
        $detail = self::nullable($info['ResponseMessage'] ?? $raw['ResponseMessage'] ?? null);

        return [$code === '0000' || $status === 'Success', $code, $detail];
    }

    private static function string(mixed $value): string
    {
        return self::nullable($value) ?? '';
    }

    private static function nullable(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return trim((string) $value);
    }

    private static function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (!is_scalar($value)) {
            return false;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes'], true);
    }

    private static function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function withoutPan(array $raw): array
    {
        unset($raw['Pan'], $raw['Cvv'], $raw['CVV']);

        return $raw;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function withoutSensitive(array $raw): array
    {
        unset($raw['Pan'], $raw['Cvv'], $raw['CVV'], $raw['PanEncrypt']);

        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = self::withoutSensitive($value);
            }
        }

        return $raw;
    }
}
