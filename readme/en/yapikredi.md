English | [Türkçe](../tr/yapikredi.md)

# Yapı Kredi PosNet

## Overview

Yapı Kredi PosNet XML is a virtual POS. SDK name is `yapikredi`. It uses the shared `PosNetGateway` class. For Albaraka Türk PosNet V1 JSON see [`albaraka.md`](albaraka.md).

The default model is 3D. `createThreeDForm()` requires a card; if there is no card, `createPaymentForm()` opens the hosted payment page. Non3D is also supported.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/yapikredi.php`](../../example/yapikredi.php).

## Gateway ID

`yapikredi` via `PaymentClient::yapikredi()` or `PaymentClient::make('yapikredi')`.

## Infrastructure

PosNet

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `terminal_id`, `posnet_id`, `enc_key`, `test_mode`, `timeout`, `lang`, `success_url` / `error_url`, optional `api_base_url` / `gateway_3d_url`, `allow_non_secure`, `payment_model`.

`secret_key` is an alias of `enc_key`. `PaymentClient::yapikredi()` or `make('yapikredi')` is used.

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

- The amount is in minor units in the SDK and is sent to PosNet as kuruş: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. `TL`, `US`, `EU`, `GB`, `JP` are sent to the bank. `TL` is treated as `TRY`.
- The order number is padded to 20 digits, and to 24 digits with the `TDSC` prefix for 3D transactions used in query / void / refund. Characters such as hyphens are stripped.
- The 3D form is encrypted with `oosRequestData`. If there is no card, `posnetData2` remains empty and the hosted payment page opens.
- The callback carries `MerchantPacket`, `BankPacket`, `Sign`. `verify()` validates the `oosResolveMerchantData` MAC; if `mdStatus=1`, it completes the financial transaction with `oosTranData` and confirms with `agreement`.
- A Non3D sale requires `allow_non_secure`. Card expiry is sent as `YYAA`.
- Void uses `reverse`, refund uses `return`, query uses `agreement`, capture uses `capt`. Void, refund, and capture first take `hostLogKey` from the query.
- The MAC is SHA-256 + Base64; `enc_key` is not placed in the form or XML.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`PosNetCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | XML API | 3D |
|-------|---------|----|
| Test | `https://setmpos.ykb.com/PosnetWebService/XML` | `https://setmpos.ykb.com/3DSWebService/YKBPaymentService` |
| Live | `https://posnet.yapikredi.com.tr/PosnetWebService/XML` | `https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService` |

When `test_mode` is on, requests go to Yapı Kredi’s test environment and no funds are charged. The bank requires a static IP.

| Field | Value |
|------|--------|
| Merchant (`merchant_id`) | `6706598320` |
| Terminal (`terminal_id`) | `67005551` |
| PosNet no (`posnet_id`) | `9644` |
| Enc key (`enc_key`) | `10,10,10,10,10,10,10,10` |
| Sample card | `5400 6375 0000 5263`, expiry `12/30`, CVV `111` |

## PHP Examples

[`example/yapikredi.php`](../../example/yapikredi.php)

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
