English | [Türkçe](../tr/akbank.md)

# Akbank JSON POS

## Overview

This is the new Akbank JSON virtual POS. SDK name is `akbank`. The old `sanalakpos.com` account is separate: [`akbank-nestpay.md`](akbank-nestpay.md).

The card and 3D Secure are collected on the Akbank hosted payment page. `pay()` and `createPaymentForm()` do not require a card.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/akbank.php`](../../example/akbank.php).

## Gateway ID

`akbank` via `PaymentClient::akbank()` or `PaymentClient::make('akbank')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_safe_id` and `terminal_safe_id` (32 characters), `secret_key`, optional `sub_merchant_id`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url` (required for `pay()`), optional `payment_url` / `api_base_url`.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | — |
| 3D Secure verify (`verify`) | — |
| Hosted payment form (`createPaymentForm`) | Yes |
| Hosted payment verify (`verifyPaymentForm`) | Yes |
| Pre-auth (`preAuth`) | — |
| Capture (`capture`) | — |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | — |
| BIN query (`queryBin`) | — |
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
| Create recurring (`createRecurring`) | — |
| Query recurring (`queryRecurring`) | — |
| Update recurring (`updateRecurring`) | — |
| Settlement (`settlement`) | — |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `14990` = 149.90 TL. `"149.90"` is sent to Akbank.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `TL` is treated as `TRY`.
- The same `order.id` must not be used a second time.
- Refund, void, and query are performed with `orderId` rather than `rrn`.
- `createPaymentForm()` returns an HTML form; `secret_key` is not placed in the form.
- `pay()` produces the same form; the response is `status=pending`.
- `verifyPaymentForm()` validates `hash` / `hashParams`; then confirms with the `1010` history. If there is no callback, it falls back to the same query with an empty `payload`.
- `cancel()` sends `1003` before end of day.
- `refund()` calculates the remaining amount from the history if no amount is given.

## 3D Secure / Hosted Payment

`createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`AkbankCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | Payment | API |
|-------|----------|-----|
| Test | `https://virtualpospaymentgatewaypre.akbank.com/payhosting` | `https://apipre.akbank.com/api/v1/payment/virtualpos` |
| Live | `https://virtualpospaymentgateway.akbank.com/payhosting` | `https://api.akbank.com/api/v1/payment/virtualpos` |

When `test_mode` is on, requests go to Akbank’s test environment and no funds are charged. The merchant, terminal, and secret key below are Akbank’s publicly published test credentials. The card and 3D Secure are entered on the hosted payment page.

| Field | Value |
|------|--------|
| Merchant Safe ID (`merchant_safe_id`) | `2023090417500272654BD9A49CF07574` |
| Terminal Safe ID (`terminal_safe_id`) | `2023090417500284633D137A249DBBEB` |
| Secret key (`secret_key`) | `3230323330393034313735303032363031353172675f357637355f3273387373745f7233725f73323333383737335f323272383774767276327672323531355f` |
| Test card | `4355 0930 0031 5232`, expiry `01/28`, CVV `264`, 3D password `123456` |

The test environment payment page opens and returns are signed. The 3D Secure step may occasionally result in `BKM 3DS Server Doğrulama Yapılamadı`. The refund, void, and query API is opened to the merchant IP address.

## PHP Examples

[`example/akbank.php`](../../example/akbank.php)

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
