English | [Türkçe](../tr/ticket.md)

# Ticket (Edenred)

## Overview

Ticket Restaurant (Edenred) is meal-card collection. SDK name is `ticket`. Card data is not requested on the SDK form; the customer pays on the Edenred secure payment screen.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/ticket.php`](../../example/ticket.php).

## Gateway ID

`ticket` via `PaymentClient::ticket()` or `PaymentClient::make('ticket')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_no`, `terminal_no`, `password`, `hash_key`, `test_mode`, `timeout` (default `30`), `success_url`, `error_url`. Optional: `result_post_url`, `api_base_url`, `service_id` (default `1000`).

`merchant_code`, `terminal_code`, `hash`, and `base_url` are other names of the same fields. `failure_url` may be used in place of `error_url`.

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
| Refund (`refund`) | — |
| Partial refund (`partialRefund`) | — |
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

- The amount is in minor units in the SDK: `12345` = 123.45 TL. Kuruş is sent to Ticket.
- Currency is `TRY` only.
- `order.id` becomes numeric `ReferenceId` / `SalesReferenceId`. The same reference must not be used a second time.
- `pay()` and `createPaymentForm()` call `POST api/Sales/Start`. A card is not requested.
- Start hash: `MerchantNo+TerminalNo+Password+SalesReferenceId+ReferenceId+ServiceId+TransactionAmount+HashKey`. SHA-256 hex is taken with ISO-8859-9 input bytes. `UserAccountId` is not included in the hash.
- Start success is validated with `Success`, `Id`, and HTTPS `VposSalesUrl`. The sale URL must be `edenred.com.tr`.
- `pay()` returns `status=pending`. The Edenred `Id` is in `transactionId` and `raw.Id`; it must be stored for Inquiry.
- Browser return alone is not sufficient. `verifyPaymentForm()` and `query()` confirm with `POST api/Sales/Inquiry`.
- Inquiry requires `Status=1`. If `amount` is provided, `TransactionAmount` must match as kuruş.
- `verifyPaymentForm()` takes the Start `Id` value with `requestId`. The `Id` in the callback is not used.

## 3D Secure / Hosted Payment

`createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

This provider has no refund or cancel method.

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

There is no refund endpoint in Ticket virtual POS live use. `SupportsRefund` is not enabled.

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | API |
|-------|-----|
| Live | `https://virtualpos-api.edenred.com.tr` |
| Test | The test root provided by Edenred; otherwise `api_base_url` |

| Operation | Path |
|-------|-----|
| Start sale | `POST /api/Sales/Start` |
| Confirm sale | `POST /api/Sales/Inquiry` |

The server IP must be defined on the Edenred side.

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/ticket.php`](../../example/ticket.php)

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
