English | [Türkçe](../tr/denizbank.md)

# DenizBank InterPos

## Overview

DenizBank InterPos is a virtual POS. SDK name is `denizbank`. The default model is the `3DHost` hosted payment page; `createPaymentForm()` does not require a card. Classic 3D (`3DModel`), 3D Pay (`3DPay`), and Non3D are also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/denizbank.php`](../../example/denizbank.php).

## Gateway ID

`denizbank` via `PaymentClient::denizbank()` or `PaymentClient::make('denizbank')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id` (ShopCode), `user_code`, `user_pass` for refund / void / query / capture / Non3D / classic 3D authorization, `merchant_pass` (3D store key; not placed in the form), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, optional `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`shop_code`, `username`, `password`, and `store_key` are aliases of the same fields. `PaymentClient::denizbank()` or `make('denizbank')` is used.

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

- The amount is in minor units in the SDK: `14990` = 149.90 TL. Two decimal places are sent to InterPos: `14990` → `149.90`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. It takes the `DenizbankCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`.
- The form is signed with SHA-1 + Base64: `ShopCode + OrderId + PurchAmount + OkUrl + FailUrl + TxnType + InstallmentCount + Rnd + merchant_pass`. `merchant_pass` and `user_pass` are not placed in the form.
- `verifyPaymentForm()` validates `HASH` / `HASHPARAMS`; `HASHPARAMS` must contain `OrderId`. On 3D Host and 3D Pay return, confirmation is done with `StatusHistory`. If there is no callback, it falls back to the same query with an empty `payload`.
- `createThreeDForm()` requires a card. If `secure_type` is `3DPay`, the form is sent as `3DPay`; otherwise classic `3DModel` is sent. Card expiry is sent as `MMYY`. For a cash payment, `InstallmentCount` is sent empty.
- On classic 3D return, if `3DStatus` is `1`–`4`, `verify()` authorizes with `NonSecure` `Auth` using `MD`, `PayerTxnId`, `Eci`, and `PayerAuthenticationCode`. On 3D Pay return, the bank completes collection; `verify()` confirms with the hash and `StatusHistory`.
- Card `pay()` returns a 3D form by default. A Non3D sale requires `allow_non_secure`.
- Pre-authorization, capture (`PostAuth`), void (`Void`), refund (`Refund`), and query (`StatusHistory`) are supported. Refund, void, query, capture, Non3D, and classic 3D authorization require `user_pass`.
- InterPos does not provide an order transaction history.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`DenizbankCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

3D Host, classic 3D, 3D Pay, Non3D, query, void, refund, and capture use the same InterPos endpoints. The test environment is IP-restricted.

| Environment | 3DHost | 3D / 3D Pay / API |
|-------|--------|-------------------|
| Test | `https://test.inter-vpos.com.tr/mpi/3DHost.aspx` | `https://test.inter-vpos.com.tr/mpi/Default.aspx` |
| Live | `https://inter-vpos.com.tr/mpi/3DHost.aspx` | `https://inter-vpos.com.tr/mpi/Default.aspx` |

When `test_mode` is on, requests go to DenizBank’s test environment and no funds are charged. Test merchant credentials are obtained from the bank; there is no publicly published test merchant. In the hosting model the card is entered on the hosted payment page; classic 3D, 3D Pay, and Non3D take the card in the request.

## PHP Examples

[`example/denizbank.php`](../../example/denizbank.php)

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
