<?php

declare(strict_types=1);

namespace OmniPayment\Gateways\Vakifbank\Requests;

use OmniPayment\Exceptions\TokenizationException;
use OmniPayment\Models\Request\CreateCustomerRequest;
use OmniPayment\Models\Request\DeleteCardRequest;
use OmniPayment\Models\Request\ListCardsRequest;
use OmniPayment\Models\Request\TokenizeRequest;
use OmniPayment\Models\Request\UpdateCardRequest;

final class CardStorageRequest
{
    public static function createCustomer(CreateCustomerRequest $request, string $merchantId, string $password): string
    {
        self::assertCustomerNumber($request->customerNumber);
        if (trim($request->name) === '') {
            throw new TokenizationException('Customer name is required for Vakıfbank CreateCustomer.');
        }

        $xml = '<CreateCustomerRequest>';
        $xml .= self::merchantCriteria($merchantId, $password);
        $xml .= '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>';
        $xml .= '<Name>' . self::escape($request->name) . '</Name>';
        $xml .= self::optional('FatherName', $request->fatherName);
        $xml .= self::optional('Address', $request->address);
        $xml .= self::optional('CityName', $request->cityName);
        $xml .= self::optional('TownName', $request->townName);
        $xml .= self::optional('Phone', $request->phone);
        $xml .= self::optional('MobilePhone', $request->mobilePhone ?? $request->phone);
        $xml .= self::optional('EmailAddress', $request->email);
        $xml .= '</CreateCustomerRequest>';

        return $xml;
    }

    public static function editCustomer(CreateCustomerRequest $request, string $merchantId, string $password): string
    {
        self::assertCustomerNumber($request->customerNumber);
        if (trim($request->name) === '') {
            throw new TokenizationException('Customer name is required for Vakıfbank EditCustomer.');
        }

        $xml = '<EditCustomerRequest>';
        $xml .= self::merchantCriteria($merchantId, $password);
        $xml .= '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>';
        $xml .= '<Name>' . self::escape($request->name) . '</Name>';
        $xml .= self::optional('FatherName', $request->fatherName);
        $xml .= self::optional('Address', $request->address);
        $xml .= self::optional('CityName', $request->cityName);
        $xml .= self::optional('TownName', $request->townName);
        $xml .= self::optional('Phone', $request->phone);
        $xml .= self::optional('MobilePhone', $request->mobilePhone ?? $request->phone);
        $xml .= self::optional('EmailAddress', $request->email);
        $xml .= '</EditCustomerRequest>';

        return $xml;
    }

    public static function createCustomerPan(TokenizeRequest $request, string $merchantId, string $password): string
    {
        self::assertCustomerNumber($request->customerNumber);

        $pan = preg_replace('/\D+/', '', $request->card->number) ?? '';
        if ($pan === '') {
            throw new TokenizationException('Card number is required for Vakıfbank CreateCustomerPan.');
        }

        $holder = trim((string) $request->card->holderName);
        if ($holder === '') {
            throw new TokenizationException('Card holder name is required for Vakıfbank CreateCustomerPan.');
        }

        $xml = '<CreateCustomerPanRequest>';
        $xml .= self::merchantCriteria($merchantId, $password);
        $xml .= '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>';
        $xml .= '<Pan>' . self::escape($pan) . '</Pan>';
        $xml .= '<ExpireDate>' . self::escape($request->card->expiryYyyyMm()) . '</ExpireDate>';
        $xml .= '<CardHolderName>' . self::escape($holder) . '</CardHolderName>';
        $xml .= '</CreateCustomerPanRequest>';

        return $xml;
    }

    public static function editCustomerPan(UpdateCardRequest $request, string $merchantId, string $password): string
    {
        self::assertCustomerNumber($request->customerNumber);
        if (trim($request->panCode) === '') {
            throw new TokenizationException('PanCode is required for Vakıfbank EditCustomerPan.');
        }

        $pan = preg_replace('/\D+/', '', $request->card->number) ?? '';
        if ($pan === '') {
            throw new TokenizationException('Card number is required for Vakıfbank EditCustomerPan.');
        }

        $holder = trim((string) $request->card->holderName);
        if ($holder === '') {
            throw new TokenizationException('Card holder name is required for Vakıfbank EditCustomerPan.');
        }

        $xml = '<EditCustomerPanRequest>';
        $xml .= self::merchantCriteria($merchantId, $password);
        $xml .= '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>';
        $xml .= '<PanCode>' . self::escape($request->panCode) . '</PanCode>';
        $xml .= '<Pan>' . self::escape($pan) . '</Pan>';
        $xml .= '<ExpireDate>' . self::escape($request->card->expiryYyyyMm()) . '</ExpireDate>';
        $xml .= '<CardHolderName>' . self::escape($holder) . '</CardHolderName>';
        $xml .= '</EditCustomerPanRequest>';

        return $xml;
    }

    public static function deleteCustomerPan(DeleteCardRequest $request, string $merchantId, string $password): string
    {
        self::assertCustomerNumber($request->customerNumber);
        if (trim($request->panCode) === '') {
            throw new TokenizationException('PanCode is required for Vakıfbank DeleteCustomerPan.');
        }

        $xml = '<DeleteCustomerPanRequest>';
        $xml .= self::merchantCriteria($merchantId, $password);
        $xml .= '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>';
        $xml .= '<PanCode>' . self::escape($request->panCode) . '</PanCode>';
        $xml .= '</DeleteCustomerPanRequest>';

        return $xml;
    }

    public static function searchCustomerPan(
        ListCardsRequest $request,
        string $merchantId,
        string $password,
        ?int $merchantType = null,
    ): string {
        self::assertCustomerNumber($request->customerNumber);

        if ($request->pageIndex < 1) {
            throw new TokenizationException('Vakıfbank card list PageIndex must be at least 1.');
        }

        if ($request->pageSize < 1 || $request->pageSize > 50) {
            throw new TokenizationException('Vakıfbank card list PageSize must be between 1 and 50.');
        }

        $merchantTypeXml = $merchantType === null
            ? '<MerchantType xsi:nil="true"/>'
            : '<MerchantType>' . $merchantType . '</MerchantType>';

        $panCodeXml = ($request->panCode !== null && $request->panCode !== '')
            ? '<PanCode>' . self::escape($request->panCode) . '</PanCode>'
            : '';

        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soap:Body>'
            . '<SearchCustomerPan xmlns="PayFlexVPosUIServerWebService">'
            . '<request>'
            . '<MerchantCriteria>'
            . '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>'
            . '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>'
            . $merchantTypeXml
            . '</MerchantCriteria>'
            . '<IsMerchantPan>' . ($request->merchantPan ? 'true' : 'false') . '</IsMerchantPan>'
            . '<CustomerPanId xsi:nil="true"/>'
            . '<CustomerId xsi:nil="true"/>'
            . $panCodeXml
            . '<CustomerNumber>' . self::escape($request->customerNumber) . '</CustomerNumber>'
            . '<PagedRequestInfo>'
            . '<PageIndex>' . $request->pageIndex . '</PageIndex>'
            . '<PageSize>' . $request->pageSize . '</PageSize>'
            . '</PagedRequestInfo>'
            . '</request>'
            . '</SearchCustomerPan>'
            . '</soap:Body>'
            . '</soap:Envelope>';
    }

    private static function merchantCriteria(string $merchantId, string $password): string
    {
        return '<MerchantCriteria>'
            . '<HostMerchantId>' . self::escape($merchantId) . '</HostMerchantId>'
            . '<MerchantPassword>' . self::escape($password) . '</MerchantPassword>'
            . '</MerchantCriteria>';
    }

    private static function optional(string $name, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return '<' . $name . '>' . self::escape($value) . '</' . $name . '>';
    }

    private static function assertCustomerNumber(string $customerNumber): void
    {
        if (trim($customerNumber) === '') {
            throw new TokenizationException('CustomerNumber is required for Vakıfbank card storage.');
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
