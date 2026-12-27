English | [Türkçe](../tr/albaraka.md)

# Albaraka Türk PosNet V1

## Overview

Albaraka Türk PosNet V1 is a JSON virtual POS. SDK name is `albaraka`. It uses the shared `PosNetV1Gateway` class. For Yapı Kredi PosNet XML see [`yapikredi.md`](yapikredi.md).

The default model is 3D. `createThreeDForm()` requires a card. `createPaymentForm()` opens the 3D Host hosted payment page with `UseOOS=1`. Non3D is also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/albaraka.php`](../../example/albaraka.php).

## Gateway ID

`albaraka` via `PaymentClient::albaraka()` or `PaymentClient::make('albaraka')`.

## Infrastructure

PosNet V1

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url`, optional `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` is an alias of `enc_key`. `PaymentClient::albaraka()` or `make('albaraka')` is used.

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

- The amount is in minor units in the SDK and is sent to PosNet V1 as kuruş: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `TL`, `US`, `EU`, `GB`, `JP` are sent to the bank. `TL` is treated as `TRY`.
- The order number is padded to 20 digits, and to 24 digits with the `TDS_` prefix for 3D transactions used in query / void / refund.
- The 3D form MAC is SHA-256 + Base64. The card form uses `MerchantNo + TerminalNo + CardNo + Cvv + ExpiredDate + Amount + enc_key`. 3D Host uses `MerchantNo + TerminalNo + Amount + enc_key`.
- Callback `Mac` / `MacParams` is validated; if `MdStatus=1`, JSON `Sale` is completed as a financial transaction with 3D data and confirmed with `TransactionInquiry`.
- A Non3D sale requires `allow_non_secure`. Card expiry is sent as `YYAA`.
- Void uses `Reverse`, refund uses `Return`, query uses `TransactionInquiry`, capture uses `Capture`. Void, refund, and capture first take `ReferenceCode` from the query.
- `enc_key` is not placed in the form or JSON.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`PosNetV1Currency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | JSON API | 3D |
|-------|----------|----|
| Test | `https://epostest.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epostest.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |
| Live | `https://epos.albarakaturk.com.tr/ALBMerchantService/MerchantJSONAPI.svc` | `https://epos.albarakaturk.com.tr/ALBSecurePaymentUI/SecureProcess/SecureVerification.aspx` |

The JSON operation name is appended to the API root: `/Sale`, `/Auth`, `/Return`, `/Reverse`, `/Capture`, `/TransactionInquiry`.

When `test_mode` is on, requests go to Albaraka’s test environment and no funds are charged. Test merchant credentials are obtained from the bank.

## PHP Examples

[`example/albaraka.php`](../../example/albaraka.php)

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
