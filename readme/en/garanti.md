English | [Türkçe](../tr/garanti.md)

# Garanti BBVA

## Overview

Garanti Virtual POS is a virtual POS. SDK name is `garanti`. The default model is the `3D_OOS_PAY` hosted payment page; the card and 3D Secure are collected on the Garanti page. Classic 3D (`3D`), 3D Pay (`3D_PAY`), and Non3D are also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/garanti.php`](../../example/garanti.php).

## Gateway ID

`garanti` via `PaymentClient::garanti()` or `PaymentClient::make('garanti')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `terminal_id`, `password` (or `prov_password`), `store_key`, optional `refund_password`, `prov_user` (default `PROVAUT`), `refund_user` (default `PROVRFN`), `user_id` (default `GARANTI`), `company_name`, `test_mode`, `timeout`, `lang`, `client_ip`, `success_url` / `error_url` (required for `pay()`), optional `payment_url` / `api_base_url`, `secure_type`, `allow_non_secure`, `sub_merchant_id`, `sub_merchant_id_path`.

The default `secure_type` is `3D_OOS_PAY`. `3D` selects classic 3D, `3D_PAY` selects 3D Pay. A dealer terminal requires `sub_merchant_id`; the default location in XML is `Terminal.SubMerchantID`, and in the 3D form `submerchantid` is added after the hash.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | Yes |
| 3D Secure verify (`verify`) | Yes |
| Hosted payment form (`createPaymentForm`) | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes |
| Pre-auth (`preAuth`) | Yes |
| Capture (`capture`) | Yes |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | Yes |
| BIN query (`queryBin`) | Yes |
| Installment query (`queryInstallments`) | — |
| Installment sale (`vftPay`) | — |
| Create customer (`createCustomer`) | — |
| Update customer (`updateCustomer`) | — |
| Tokenize (`tokenize`) | — |
| Update card (`updateCard`) | — |
| List cards (`listCards`) | — |
| Delete card (`deleteCard`) | — |
| Verify card (`verifyCard`) | — |
| Campaign query (`queryCampaigns`) | — |
| Points query (`queryPoints`) | — |
| Pay with points (`payWithPoints`) | — |
| Agriculture sale (`agricultureSale`) | — |
| Create recurring (`createRecurring`) | Yes |
| Query recurring (`queryRecurring`) | Yes |
| Update recurring (`updateRecurring`) | Yes |
| Settlement (`settlement`) | — |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `14990` = 149.90 TL. `14990` is sent to Garanti.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. It takes the `GarantiCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`. RUB is sent to the bank as `810`.
- `createPaymentForm()` does not require a card. `createThreeDForm()` requires a card; if `secure_type` is `3D_PAY`, the form is sent as `3D_PAY`, otherwise classic `3D` is sent. Card expiry is sent as `MMYY`.
- On classic 3D return, `verify()` authorizes with `CardholderPresentCode=13` and `Secure3D` if `mdstatus=1`. On 3D Pay return, the bank completes collection; `verify()` confirms with the hash and `orderinq`.
- Card `pay()` returns a 3D form by default. A Non3D sale requires `allow_non_secure`; the hash includes the card number.
- The same `order.id` must not be used a second time.
- The form is signed with SHA-512; `password` and `store_key` are not placed in the form.
- `verifyPaymentForm()` validates `hash` / `hashparams`; then confirms with `orderinq`. If there is no callback, it falls back to the same query with an empty `payload`.
- `queryDetailed()` returns the `orderhistoryinq` order history. `queryBin()` queries BIN with `bininq`.
- Recurring payment requires `allow_non_secure`. `createRecurring()` sends the `Order.Recurring` block. `queryRecurring()` reads the order history. `updateRecurring()` performs `recurringvoid` only with `status=cancel`; this operation uses `PROVAUT`.
- Refund, void, query, and capture require the XML API password. Void and refund use `PROVRFN`; sale / query / capture / BIN / history / recurringvoid use `PROVAUT`.
- Void, refund, and capture first query and take `RetrefNum`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY, RUB (`GarantiCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

Classic 3D, 3D Pay, hosted payment, Non3D, BIN, order history, and recurring payment use the same endpoints.

| Environment | Payment | API |
|-------|----------|-----|
| Test | `https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine` | `https://sanalposprovtest.garantibbva.com.tr/VPServlet` |
| Live | `https://sanalposprov.garanti.com.tr/servlet/gt3dengine` | `https://sanalposprov.garanti.com.tr/VPServlet` |

When `test_mode` is on, requests go to Garanti’s test environment and no funds are charged. In the hosting model the card is entered on the hosted payment page; classic 3D, 3D Pay, and Non3D take the card in the request.

| Field | Value |
|------|--------|
| Merchant (`merchant_id`) | `7000679` |
| Terminal (`terminal_id`) | `30691297` |
| Authorization password (`password`) | `123qweASD/` |
| Store key (`store_key`) | `12345678` |
| Test card | `4282 2090 0434 8015`, expiry `08/27`, CVV `123`, 3D password `147852` |

## PHP Examples

[`example/garanti.php`](../../example/garanti.php)

## Testing and Verification Status

| Status | Value |
| --- | --- |
| Implemented | Yes |
| Mock Tested | Yes |
| Sandbox Verified | Not Verified |
| Production Verified | Not Verified |

Mock HTTP tests do not prove sandbox or production verification.

## Official API Documentation

This repository does not currently record a verified official documentation URL for this provider. Use the provider’s own merchant documentation. Endpoint URLs above come from the current gateway configuration and existing provider notes.

## Known Limitations

- Capability support is limited to the table above.
- Shared amount conversion uses two decimal places for every currency, including JPY.
- The SDK does not provide idempotency keys or persistent callback replay protection.
- Sandbox and production verification status is Not Verified.
