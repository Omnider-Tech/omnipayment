<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Iyzico\Requests;

use OmniPayment\Exceptions\PaymentException;
use OmniPayment\Gateways\Iyzico\IyzicoCurrency;
use OmniPayment\Gateways\Iyzico\Support\IyzicoJson;
use OmniPayment\Models\Request\PaymentFormRequest as PaymentFormRequestModel;
use OmniPayment\Support\Currency;

final class PaymentFormRequest
{
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function payload(
        PaymentFormRequestModel $request,
        array $config,
        string $locale,
        string $clientIp,
        int $installment,
        string $txnType,
    ): array {
        $currency = self::requireCurrency($request->currency);

        if ($request->amount <= 0) {
            throw new PaymentException('iyzico amount must be greater than 0.');
        }

        $orderId = trim($request->order->id);
        if ($orderId === '') {
            throw new PaymentException('order.id is required for iyzico payment form.');
        }

        $callbackUrl = trim($request->successUrl);
        self::assertHttpsUrl($callbackUrl, 'successUrl');

        $price = Currency::toDecimal($request->amount);
        $buyer = self::buyer($request, $config, $clientIp);
        $billing = self::address($request->billingAddress, $config['billing_address'] ?? $config['billingAddress'] ?? null, $buyer, 'billingAddress');
        $basketItems = self::basketItems($request, $config, $orderId, $price);
        $needsShipping = self::needsShipping($basketItems);

        $payload = [
            'locale' => $locale,
            'conversationId' => $orderId,
            'price' => $price,
            'paidPrice' => $price,
            'currency' => $currency->value,
            'basketId' => $orderId,
            'paymentGroup' => 'PRODUCT',
            'callbackUrl' => $callbackUrl,
            'enabledInstallments' => self::installments($config, $installment),
            'buyer' => $buyer,
            'billingAddress' => $billing,
            'basketItems' => $basketItems,
        ];

        if ($needsShipping) {
            $payload['shippingAddress'] = self::address(
                $request->shippingAddress,
                $config['shipping_address'] ?? $config['shippingAddress'] ?? null,
                $buyer,
                'shippingAddress',
            );
        }

        $cardUserKey = trim((string) ($request->cardUserKey ?? $config['card_user_key'] ?? $config['cardUserKey'] ?? ''));
        if ($cardUserKey !== '') {
            $payload['cardUserKey'] = $cardUserKey;
        }

        if ($txnType === 'preauth') {
            $payload['paymentGroup'] = 'PRODUCT';
        }

        return $payload;
    }

    public static function requireCurrency(string $currency): IyzicoCurrency
    {
        $parsed = IyzicoCurrency::tryFromRequest($currency);
        if ($parsed === null) {
            throw new PaymentException("iyzico currency [{$currency}] is not supported.");
        }

        return $parsed;
    }

    public static function assertCurrency(string $currency): void
    {
        self::requireCurrency($currency);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function buyer(PaymentFormRequestModel $request, array $config, string $clientIp): array
    {
        $source = $request->buyer ?? (is_array($config['buyer'] ?? null) ? $config['buyer'] : []);
        $email = trim((string) ($source['email'] ?? $request->customerEmail ?? ''));
        $ip = trim((string) ($source['ip'] ?? $request->clientIp ?? $clientIp));
        $name = trim((string) ($source['name'] ?? ''));
        $surname = trim((string) ($source['surname'] ?? ''));

        $buyer = [
            'id' => self::required($source['id'] ?? null, 'buyer.id'),
            'name' => self::required($name !== '' ? $name : null, 'buyer.name'),
            'surname' => self::required($surname !== '' ? $surname : null, 'buyer.surname'),
            'identityNumber' => self::required($source['identityNumber'] ?? $source['identity_number'] ?? null, 'buyer.identityNumber'),
            'email' => self::required($email !== '' ? $email : null, 'buyer.email'),
            'gsmNumber' => self::required($source['gsmNumber'] ?? $source['gsm_number'] ?? $source['phone'] ?? null, 'buyer.gsmNumber'),
            'registrationAddress' => self::required($source['registrationAddress'] ?? $source['registration_address'] ?? $source['address'] ?? null, 'buyer.registrationAddress'),
            'city' => self::required($source['city'] ?? null, 'buyer.city'),
            'country' => self::required($source['country'] ?? 'Turkey', 'buyer.country'),
            'ip' => $ip !== '' ? $ip : '127.0.0.1',
        ];

        foreach (['zipCode' => 'zip_code', 'registrationDate' => 'registration_date', 'lastLoginDate' => 'last_login_date'] as $camel => $snake) {
            $value = self::optional($source[$camel] ?? $source[$snake] ?? null);
            if ($value !== null) {
                $buyer[$camel] = $value;
            }
        }

        return $buyer;
    }

    /**
     * @param array<string, mixed>|null $requestAddress
     * @param array<string, mixed> $buyer
     * @return array<string, string>
     */
    public static function address(?array $requestAddress, mixed $configAddress, array $buyer, string $label): array
    {
        $source = $requestAddress ?? (is_array($configAddress) ? $configAddress : []);
        $contact = trim((string) ($source['contactName'] ?? $source['contact_name'] ?? ''));
        if ($contact === '') {
            $contact = trim($buyer['name'] . ' ' . $buyer['surname']);
        }

        $address = [
            'address' => self::required($source['address'] ?? $buyer['registrationAddress'] ?? null, $label . '.address'),
            'contactName' => self::required($contact !== '' ? $contact : null, $label . '.contactName'),
            'city' => self::required($source['city'] ?? $buyer['city'] ?? null, $label . '.city'),
            'country' => self::required($source['country'] ?? $buyer['country'] ?? 'Turkey', $label . '.country'),
        ];

        $zip = self::optional($source['zipCode'] ?? $source['zip_code'] ?? $buyer['zipCode'] ?? null);
        if ($zip !== null) {
            $address['zipCode'] = $zip;
        }

        return $address;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array<string, mixed>>
     */
    public static function basketItems(PaymentFormRequestModel $request, array $config, string $orderId, string $price): array
    {
        $items = $request->basketItems ?? (is_array($config['basket_items'] ?? $config['basketItems'] ?? null)
            ? ($config['basket_items'] ?? $config['basketItems'])
            : null);

        if (!is_array($items) || $items === []) {
            return [[
                'id' => $orderId,
                'price' => $price,
                'name' => trim((string) ($request->order->description ?? '')) ?: $orderId,
                'category1' => 'PRODUCT',
                'itemType' => 'VIRTUAL',
            ]];
        }

        $normalized = [];
        $sum = 0;
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw new PaymentException('iyzico basketItems must be objects.');
            }
            $itemPrice = $item['price'] ?? null;
            if ($itemPrice === null || $itemPrice === '') {
                throw new PaymentException("iyzico basketItems[{$index}].price is required.");
            }
            $decimal = is_int($itemPrice) ? Currency::toDecimal($itemPrice) : IyzicoJson::formatPrice($itemPrice);
            if (is_int($itemPrice)) {
                $sum += $itemPrice;
            } else {
                $sum += Currency::toMinor((string) $itemPrice);
            }

            $normalized[] = [
                'id' => self::required($item['id'] ?? null, "basketItems[{$index}].id"),
                'price' => $decimal,
                'name' => self::required($item['name'] ?? null, "basketItems[{$index}].name"),
                'category1' => self::required($item['category1'] ?? $item['category'] ?? 'PRODUCT', "basketItems[{$index}].category1"),
                'itemType' => strtoupper((string) ($item['itemType'] ?? $item['item_type'] ?? 'PHYSICAL')),
            ];
            $category2 = self::optional($item['category2'] ?? null);
            if ($category2 !== null) {
                $normalized[$index]['category2'] = $category2;
            }
            if (!in_array($normalized[$index]['itemType'], ['PHYSICAL', 'VIRTUAL'], true)) {
                throw new PaymentException("iyzico basketItems[{$index}].itemType must be PHYSICAL or VIRTUAL.");
            }
            $subMerchantKey = self::optional($item['subMerchantKey'] ?? $item['sub_merchant_key'] ?? null);
            if ($subMerchantKey !== null) {
                $normalized[$index]['subMerchantKey'] = $subMerchantKey;
            }
            $subMerchantPrice = $item['subMerchantPrice'] ?? $item['sub_merchant_price'] ?? null;
            if ($subMerchantPrice !== null && $subMerchantPrice !== '') {
                $normalized[$index]['subMerchantPrice'] = is_int($subMerchantPrice)
                    ? Currency::toDecimal($subMerchantPrice)
                    : IyzicoJson::formatPrice($subMerchantPrice);
            }
            $withholding = $item['withholdingTax'] ?? $item['withholding_tax'] ?? null;
            if ($withholding !== null && $withholding !== '') {
                $normalized[$index]['withholdingTax'] = is_int($withholding)
                    ? Currency::toDecimal($withholding)
                    : IyzicoJson::formatPrice($withholding);
            }
        }

        $expected = Currency::toMinor($price);
        if ($sum !== $expected) {
            throw new PaymentException('iyzico basketItems prices must sum to the payment amount.');
        }

        return $normalized;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private static function needsShipping(array $items): bool
    {
        foreach ($items as $item) {
            if (($item['itemType'] ?? '') === 'PHYSICAL') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<int>
     */
    private static function installments(array $config, int $installment): array
    {
        $configured = $config['enabled_installments'] ?? $config['enabledInstallments'] ?? null;
        if (is_array($configured) && $configured !== []) {
            return array_values(array_map(static fn (mixed $value): int => max(1, (int) $value), $configured));
        }

        if ($installment > 1) {
            return [1, $installment];
        }

        return [1, 2, 3, 6, 9, 12];
    }

    private static function required(mixed $value, string $field): string
    {
        $string = trim((string) $value);
        if ($string === '') {
            throw new PaymentException("iyzico {$field} is required.");
        }

        return $string;
    }

    private static function optional(mixed $value): ?string
    {
        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private static function assertHttpsUrl(string $url, string $field): void
    {
        if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new PaymentException("iyzico {$field} must use HTTPS.");
        }
    }
}
