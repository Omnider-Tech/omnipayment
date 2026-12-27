English | [Türkçe](../tr/tosla.md)

# Tosla

## Overview

Tosla (formerly AKÖde) is not a bank virtual POS; it is an external payment institution. SDK name is `tosla`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/tosla.php`](../../example/tosla.php).

## Gateway ID

`tosla` via `PaymentClient::tosla()` or `PaymentClient::make('tosla')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id` (`clientId`), `username` (`apiUser`), `password` (`apiPass`), `test_mode`, `timeout`, `success_url` (required for `pay()`), optional `error_url`, `api_base_url`, `allow_non_secure`.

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
| Installment query (`queryInstallments`) | Yes |
| Installment sale (`vftPay`) | Yes |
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

- The amount is in minor units in the SDK and is sent to Tosla as kuruş: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`, `RUB`. If omitted, `TRY` is sent. `TL` is treated as `TRY`. An ISO numeric code is sent to Tosla: TRY `949`.
- Installment `1` is a single charge and is sent to Tosla as `0`. `2`–`12` is the installment count.
- If there is no card, `pay()` opens a `threeDPayment` session and redirects to the hosted payment page. If a card is present, Non3D `Payment` is called; this requires `allow_non_secure`.
- For 3D, `createThreeDForm()` opens a session and POSTs the card to the `ProcessCardForm` address. Collection is completed on the callback; there is no second authorization.
- `verify()` validates the callback `Hash` value. The hash is the SHA-512 + Base64 digest of the `HashParameters` fields with `apiPass`. Success requires `MdStatus=1` and `BankResponseCode=00`.
- `verifyPaymentForm()` validates the same callback, then performs `inquiry`.
- The same `order.id` must not be used a second time.
- Void uses `void`, refund uses `refund`, query uses `inquiry`, pre-authorization uses `threeDPreAuth`, capture uses `postAuth`.
- Installments: `queryInstallments()` reads `GetInstallmentOptions`. The amount is sent as kuruş; the selected installment’s `Amount` value becomes `vftAmount`.
- Order transaction history: `queryDetailed()` reads `history`.

Request hash: SHA-512 + Base64(`apiPass + clientId + apiUser + rnd + timeSpan`). `timeSpan` is in `YmdHis` format.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY, RUB (`ToslaCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | API |
|-------|-----|
| Test | `https://prepentegrasyon.tosla.com/api/Payment` |
| Live | `https://entegrasyon.tosla.com/api/Payment` |

The 3D card form goes to `{api}/ProcessCardForm`, hosted payment goes to `{api}/threeDSecure/{ThreeDSessionId}`.

When `test_mode` is on, requests go to the Tosla test environment and no funds are charged. Credentials are obtained from the Tosla panel.

## PHP Examples

[`example/tosla.php`](../../example/tosla.php)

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
