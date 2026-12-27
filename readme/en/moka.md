English | [Türkçe](../tr/moka.md)

# Moka

## Overview

Moka United is not a bank virtual POS; it is an external payment institution. SDK name is `moka`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/moka.php`](../../example/moka.php).

## Gateway ID

`moka` via `PaymentClient::moka()` or `PaymentClient::make('moka')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`dealer_code`, `username`, `password`, `test_mode`, `timeout`, `success_url`, `error_url`. Optional: `allow_non_secure`, `client_ip`, `software`, `api_base_url`, `webpos_base_url`.

`dealerCode` and `merchant_id` may be used in place of `dealer_code`.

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
| Webhook acknowledgement (`webhookAcknowledgement`) | Yes |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `2750` = 27.50 TL. A decimal amount is sent to Moka.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`. If omitted, `TRY` is sent. `TL` is treated as `TRY`. `TL` is sent to Moka.
- CheckKey: `DealerCode + "MK" + Username + "PD" + Password` SHA-256 hex.
- `order.id` becomes `OtherTrxCode`. The same code must not be used a second time.
- `ClientIP` is required; it is provided with request `clientIp` or config `client_ip`.
- If there is no card, `pay()` produces a hosted payment page. If a card is present and `allow_non_secure` is on, `DoDirectPayment` is called. Otherwise 3D `DoDirectPaymentThreeD` is used.
- `createThreeDForm()` sends the card from the server to Moka; the user is redirected to the returned `Url`. `CodeForHash` must be stored.
- `verify()` validates the callback `hashValue`. `SHA256(CodeForHash + "T")` is success, `SHA256(CodeForHash + "F")` is failure. `CodeForHash` must be uppercase. `verifyEnrollmentRequestId` is this value.
- `createPaymentForm()` opens the hosted payment page with `CreateWebPosRequest`. The card is collected on the Moka page.
- `verifyPaymentForm()` validates the callback hash, then reads `GetDealerPaymentTrxDetailList`.
- `query()` reads the detail list with `OtherTrxCode` or `PaymentId`. `PaymentStatus=2` and `TrxStatus=1` mean collection.
- Void uses `DoVoid`, refund uses `DoCreateRefundRequest`, pre-authorization uses `IsPreAuth=1`, capture uses `DoCapture`. Void, refund, and capture require `trxCode` / `VirtualPosOrderId` or `OtherTrxCode`.
- `queryInstallments()` reads `DoCalcPaymentAmount`. BIN is the first 8 digits of the card.
- `queryBin()` reads `GetBankCardInformation`. The request is inside `BankCardInformationRequest`; BIN is the first 8 digits.
- `queryDetailed()` reads the same detail list. `TrxType=4` and `TrxStatus=1` is a refund, `TrxType=3` and `TrxStatus=1` is a void.
- The notification URL expects plain-text `OK`. `webhookAcknowledgement()` produces this response.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP (`MokaCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | API | Hosted payment |
|-------|-----|-------------|
| Test | `https://service.refmokaunited.com` | `https://clientwebpos.refmokaunited.com` |
| Live | `https://service.mokaunited.com` | `https://clientwebpos.mokaunited.com` |

| Operation | Path |
|-------|-----|
| Non3D sale | `POST /PaymentDealer/DoDirectPayment` |
| 3D sale | `POST /PaymentDealer/DoDirectPaymentThreeD` |
| Hosted payment | `POST /Api/WebPos/CreateWebPosRequest` |
| Query | `POST /PaymentDealer/GetDealerPaymentTrxDetailList` |
| Void | `POST /PaymentDealer/DoVoid` |
| Refund | `POST /PaymentDealer/DoCreateRefundRequest` |
| Capture | `POST /PaymentDealer/DoCapture` |
| Installment | `POST /PaymentDealer/DoCalcPaymentAmount` |
| BIN | `POST /PaymentDealer/GetBankCardInformation` |

The server IP must be defined on the Moka side.

When `test_mode` is on, requests go to the Moka test environment. Test cards are in the Moka documentation: Akbank Mastercard `5127541122223332`, expiry `12/2030`, CVC `000`.

## PHP Examples

[`example/moka.php`](../../example/moka.php)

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
