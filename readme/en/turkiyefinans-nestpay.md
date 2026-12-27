English | [Türkçe](../tr/turkiyefinans-nestpay.md)

# Türkiye Finans NestPay

## Overview

Türkiye Finans NestPay is a virtual POS. SDK name is `turkiyefinans_nestpay`. It uses the shared NestPay protocol.

The default model is the `3d_pay_hosting` hosted payment page; `createPaymentForm()` does not require a card. Classic 3D (`3d`), 3D Pay (`3d_pay`), 3D Host (`3d_host`), and Non3D are also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/turkiyefinans_nestpay.php`](../../example/turkiyefinans_nestpay.php).

## Gateway ID

`turkiyefinans_nestpay` via `PaymentClient::turkiyefinansNestpay()` or `PaymentClient::make('turkiyefinans_nestpay')`.

## Infrastructure

NestPay

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`client_id`, `store_key`, `username` / `password` for refund / void / query / capture / Non3D / recurring payment, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, optional `notify_url`, `payment_url`, `api_base_url`, `store_type`, `allow_non_secure`, `client_ip`.

`PaymentClient::turkiyefinansNestpay()` or `make('turkiyefinans_nestpay')` is used.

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

- The amount is in minor units in the SDK. It is sent to NestPay as a decimal: `14990` → `149.90`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL` is treated as `TRY`. If omitted, `TRY` is sent.
- The form is signed with ver3 SHA-512; `store_key` is not placed in the form.
- `verifyPaymentForm()` validates `HASH`, `clientid`, `oid`, and `amount`; then confirms with `ORDERSTATUS`.
- `createThreeDForm()` requires a card. If `store_type` is `3d_pay`, the form is sent as `3d_pay`; otherwise classic `3d` is sent.
- On classic 3D return, `verify()` performs CC5 Auth/PreAuth authorization if `mdStatus=1`. On 3D Pay return, the bank completes collection; `verify()` confirms with the hash and `ORDERSTATUS`.
- If `store_type` is `3d_host`, the card is collected on the bank page; `verifyPaymentForm()` performs CC5 authorization after `mdStatus=1`.
- Card `pay()` returns a 3D form by default. A Non3D sale requires `allow_non_secure`.
- Callback field names must be passed as-is; PHP `$_POST` may convert dotted names to underscores.
- `queryDetailed()` returns the `ORDERHISTORY` transaction history.
- Recurring payment is an Auth sale with `PbOrder`; there are no installments. `queryRecurring()` requires `RECURRINGID`. `updateRecurring()` cancels remaining records with `status=cancel`.
- Pre-authorization, capture, void, refund, and query are supported. Refund, void, query, capture, Non3D, and recurring payment require an XML API user.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY, RUB (`NestPayCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | Payment | API |
|-------|----------|-----|
| Test | `https://entegrasyon.asseco-see.com.tr/fim/est3Dgate` | `https://entegrasyon.asseco-see.com.tr/fim/api` |
| Live | `https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate` | `https://sanalpos.turkiyefinans.com.tr/fim/api` |

When `test_mode` is on, requests go to Payten’s test environment and no funds are charged. In the hosting model the card is entered on the hosted payment page; classic 3D and Non3D take the card in the request.

| Field | Value |
|------|--------|
| Merchant no (`client_id`) | `700655000200` |
| Store key (`store_key`) | `STORE_KEY_PLACEHOLDER` |
| API user (`username` / `password`) | `USERNAME_PLACEHOLDER` / `PASSWORD_PLACEHOLDER` |
| Test card | `4546 7112 3456 7894`, expiry `12/26`, CVV `000` |

Use the sandbox `store_key` and `password` issued by the bank or Payten. Do not commit those values.

Obtain sandbox credentials from the bank test documentation. `store_type=3d_pay` is used for 3D Pay, `store_type=3d_pay_hosting` for Hosting.

## PHP Examples

[`example/turkiyefinans_nestpay.php`](../../example/turkiyefinans_nestpay.php)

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
