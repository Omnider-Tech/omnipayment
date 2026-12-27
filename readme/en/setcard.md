English | [Türkçe](../tr/setcard.md)

# Setcard

## Overview

Setcard is meal-card collection. SDK name is `setcard`. Card number, CVV, and expiry are not requested. The default collection flow is QR; `createPaymentForm()` is used for Web 1.2.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/setcard.php`](../../example/setcard.php).

## Gateway ID

`setcard` via `PaymentClient::setcard()` or `PaymentClient::make('setcard')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id`, `terminal_id`, `store_key`, `test_mode`, `timeout`, `success_url` / `error_url`.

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
| Cancel (`cancel`) | — |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | Yes |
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

- The amount is in minor units in the SDK. A decimal string is sent to Setcard.
- Currency is `TRY` only.
- `pay()` does not require a card; `order.id` is required. The response returns `status=pending`; the QR is in the `qrCode` field.
- Collection is finalized with `query()`; `orderId` and `amount` are required. `PAY00001` is treated as pending.
- The same order number must not be used a second time.

## 3D Secure / Hosted Payment

`createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `reversal()` is supported.

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Provider-Specific Operations

- Refund is performed with `refund()` / `partialRefund()`; `referenceTransactionId` is the OrderQuery `transactionid`, and `orderId` is also required.
- The partial refund amount is the amount to be refunded.
- Technical reversal `reversal()` requires the same reference and `orderId`.
- `queryDetailed()` returns sale, refund, and net amount as minor units; `orderId` is sufficient.
- Web 1.2: `createPaymentForm()` produces an HTML form; `verifyPaymentForm()` validates the callback hash and confirms with `OrderQuery`.

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| QR / payment API | `https://apitest.setcard.com.tr/VirtualPaymentServices/Payment/` | `https://api.setcard.com.tr/VirtualPaymentServices/Payment/` |
| Query / refund API | `https://apitest.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` | `https://api.setcard.com.tr/VirtualPaymentServices/VirtualPayment/` |
| Web 1.2 form | `https://setcard.com.tr/qrGate` | `https://setcard.com.tr/qrGate` |

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/setcard.php`](../../example/setcard.php)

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
