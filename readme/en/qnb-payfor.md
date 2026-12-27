English | [Türkçe](../tr/qnb-payfor.md)

# QNB PayFor

## Overview

QNB PayFor is a virtual POS. SDK name is `qnb_payfor`. It is for the new QNB PayFor account. The old QNB NestPay is separate: [`qnb-nestpay.md`](qnb-nestpay.md). `make('finansbank_payfor')` is the same gateway.

The default model is the `3DHost` hosted payment page; `createPaymentForm()` does not require a card. Classic 3D (`3DModel`), 3D Pay (`3DPay`), and Non3D are also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/qnb_payfor.php`](../../example/qnb_payfor.php).

## Gateway ID

`qnb_payfor` via `PaymentClient::qnbPayfor()` or `PaymentClient::make('qnb_payfor')`. Alias `finansbank_payfor` resolves to the same gateway.

## Infrastructure

PayFor

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `user_code`, `user_pass` for refund / void / query / capture / Non3D / classic 3D authorization, `merchant_pass`, `mbr_id` (default `5`), `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, optional `payment_url` / `gateway_3d_url` / `api_base_url`, `secure_type`, `allow_non_secure`.

`PaymentClient::qnbPayfor()` or `make('qnb_payfor')` is used.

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

- The amount is in minor units in the SDK. A truncated decimal is sent to PayFor: `14990` → `149.9`, `100` → `1`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. `TL` is treated as `TRY`. If omitted, `TRY` is sent.
- The form is signed with SHA-1 + Base64; `merchant_pass` and `user_pass` are not placed in the form.
- `verifyPaymentForm()` validates `ResponseHash`, `MerchantID`, `OrderId`, and the amount; then confirms with `OrderInquiry`. If there is no callback, it falls back to the same query with an empty `payload`.
- `createThreeDForm()` requires a card. If `secure_type` is `3DPay`, the form is sent as `3DPay`; otherwise classic `3DModel` is sent. Card expiry is sent as `MMYY`.
- On classic 3D return, `verify()` authorizes with `3DModelPayment` using `RequestGuid` if `3DStatus=1`. On 3D Pay return, the bank completes collection; `verify()` confirms with the hash and `OrderInquiry`.
- Card `pay()` returns a 3D form by default. A Non3D sale requires `allow_non_secure`.
- `queryDetailed()` returns the `Report` / `TxnHistory` transaction history.
- Pre-authorization, capture, void, refund, and query are supported. Refund, void, query, capture, Non3D, and classic 3D authorization require `user_pass`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY, RUB (`PayForCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | 3DHost | 3D / 3D Pay | API |
|-------|--------|-------------|-----|
| Test | `https://vpostest.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpostest.qnb.com.tr/Gateway/Default.aspx` | `https://vpostest.qnb.com.tr/Gateway/XMLGate.aspx` |
| Live | `https://vpos.qnb.com.tr/Gateway/3DHost.aspx` | `https://vpos.qnb.com.tr/Gateway/Default.aspx` | `https://vpos.qnb.com.tr/Gateway/XMLGate.aspx` |

When `test_mode` is on, requests go to the bank’s test environment and no funds are charged. In the hosting model the card is entered on the hosted payment page; classic 3D, 3D Pay, and Non3D take the card in the request.

| Field | Value |
|------|--------|
| Merchant (`merchant_id`) | `085300000009704` |
| API user (`user_code`) | `QNB_API_KULLANICI_3DPAY` |
| API password (`user_pass`) | `UcBN0` |
| 3D key (`merchant_pass`) | `12345678` |
| Institution code (`mbr_id`) | `5` |
| Test card | `4155 6501 0041 6111`, expiry `01/28`, CVV `123` |

## PHP Examples

[`example/qnb_payfor.php`](../../example/qnb_payfor.php)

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
