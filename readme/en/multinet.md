English | [Türkçe](../tr/multinet.md)

# Multinet

## Overview

Multinet is meal-card 3D collection. SDK name is `multinet`. The card, wallet, and OTP are collected on the Multinet 3D page.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/multinet.php`](../../example/multinet.php).

## Gateway ID

`multinet` via `PaymentClient::multinet()` or `PaymentClient::make('multinet')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant_id` (if short, padded on the left with `0` to 6 digits), `terminal_id`, `salt_key`, `merchant_product_id` (default `142`), `test_mode`, `timeout`, `success_url` / `error_url` (required for `pay()`), a ready `token` or `app_token` / `email` / `password` for Login, optional `payment_url` / `api_base_url`.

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

- The amount is in minor units in the SDK: `1000` = 10.00 TL. `1000TRY` is sent to Multinet.
- Currency is `TRY` only.
- `pay()` and `createPaymentForm()` do not require a card.
- The same `order.id` / `transferClientRequestRefNo` must not be used a second time.
- `createPaymentForm()` returns an HTML form. `fields.requestId` and `fields.transferClientRequestRefNo` must be stored.
- `pay()` produces the same form; the response is `status=pending`, HTML is in `raw['html']`, and the tracking id is in `raw['requestId']`.
- For `pay()`, config `success_url` / `error_url` must be HTTPS.

## 3D Secure / Hosted Payment

`createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `reversal()` is supported.

## Transaction Query

`query()` is supported.

## Provider-Specific Operations

- `verifyPaymentForm()` validates `hasError`, `resultCode`, `responseSign`, and the stored `requestId`; then confirms with `GetValidTransactionInfo`.
- If the query does not yet find a record, the response remains `pending`. If there is no callback, it falls back to the same query with an empty `payload`.
- Query success requires `ResultCode=0`, `State=1`, and `Process=1`; if `amount` is provided, the amount must also match. `65510` and `22161` are treated as pending.
- Refund queries first: partial uses `reason=9`, full amount and `Cancelable` uses `reason=2`, only `IsRefundable` uses `reason=4`. If `reason=2` fails and the sale is still refundable, `reason=4` is tried once more.
- Technical reversal `reversal()` requires the client reference (`reason=3`).

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| 3D form | `https://test-multinet-webpos-merchant.inventiv.services/ThreeDPayment/ThreeDPayment` | `https://multiwebpos.multinet.com.tr/ThreeDPayment/ThreeDPayment` |
| REST | `https://test-posvent-rest.inventiv.services` | `https://webservices.multinet.com.tr/acquiring.rest` |

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/multinet.php`](../../example/multinet.php)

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
