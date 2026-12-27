English | [Türkçe](../tr/ziraat-payflex.md)

# Ziraat Bank PayFlex

## Overview

Ziraat Bankası PayFlex is a virtual POS. SDK name is `ziraat_payflex`. It uses the shared `PayFlexGateway` class. Ziraat NestPay is separate: [`ziraat-nestpay.md`](ziraat-nestpay.md).

The card is collected on the merchant form. 3D Secure uses `createThreeDForm()` / `verify()`; then `pay()` completes the payment. A non-secure sale requires `allow_non_secure`.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/ziraat_payflex.php`](../../example/ziraat_payflex.php).

## Gateway ID

`ziraat_payflex` via `PaymentClient::ziraatPayflex()` or `PaymentClient::make('ziraat_payflex')`.

## Infrastructure

PayFlex

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `password`, `terminal_no`, `test_mode`, `timeout`, `allow_non_secure`, `success_url` / `failure_url`, optional `enrollment_url` / `vpos_url` / `search_url`, `merchant_type`, and `sub_merchant_id`.

`PaymentClient::ziraatPayflex()` or `make('ziraat_payflex')` is used.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | Yes |
| 3D Secure verify (`verify`) | Yes |
| Hosted payment form (`createPaymentForm`) | — |
| Hosted payment verify (`verifyPaymentForm`) | — |
| Pre-auth (`preAuth`) | Yes |
| Capture (`capture`) | Yes |
| Cancel (`cancel`) | Yes |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | Yes |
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
| Create recurring (`createRecurring`) | Yes |
| Query recurring (`queryRecurring`) | — |
| Update recurring (`updateRecurring`) | — |
| Settlement (`settlement`) | — |
| Verify OTP (`verifyOtp`) | — |
| Resend OTP (`resendOtp`) | — |
| Webhook signature verification (`verifyWebhook`) | — |
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `1050` = 10.50. `10.50` is sent to the bank.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. It takes the `PayFlexCurrency` value; if omitted, `TRY` is sent. `TL` is treated as `TRY`.
- `pay()` requires a card and `clientIp`.
- Half secure is disabled; 3D is accepted only as full secure (`Status=Y`, `MdStatus=1`, ECI `02|05`).
- The `TransactionId` in the response is stored; void, refund, capture, and query are performed with it.
- The MPI password and the VPOS password may be separate at the bank. Preprod is slow; 120 is recommended for `timeout`.
- In the test MPI request, `Currency` 840 (USD) is requested; the transaction currency is used on the VPOS side.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. 

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. `reversal()` is supported.

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

Pre-authorization, capture, void, refund, partial refund, technical reversal, query, and recurring sale (`createRecurring`) are supported. Card storage, points, agricultural card, installment query, recurring payment query / update, and UIService reconciliation are not available at this bank; `PaymentClient` rejects these methods.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`PayFlexCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| 3D Enrollment | `https://preprod.payflex.com.tr/ZiraatBank/MpiWeb/Enrollment.aspx` | `https://mpi.ziraatbank.com.tr/Enrollment.aspx` |
| VPOS | `https://preprod.payflex.com.tr/Ziraatbank/VposWeb/v3/Vposreq.aspx` | `https://sanalpos.ziraatbank.com.tr/v4/v3/Vposreq.aspx` |
| Query | `https://preprod.payflex.com.tr/ZIRAATBANK/UIWebService/Search.aspx` | `https://sanalpos.ziraatbank.com.tr/v4/UIWebService/Search.aspx` |

When `test_mode` is on, requests go to the bank’s test environment and no funds are charged.

| Field | Value |
|------|--------|
| Merchant (`merchant_id`) | `000000000281567` |
| MPI password (`password`) | `123456` |
| Terminal (`terminal_no`) | Obtained from the bank |

## PHP Examples

[`example/ziraat_payflex.php`](../../example/ziraat_payflex.php)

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
