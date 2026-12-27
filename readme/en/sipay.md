English | [Türkçe](../tr/sipay.md)

# Sipay

## Overview

Sipay is not a bank virtual POS; it is an external payment institution. SDK name is `sipay`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/sipay.php`](../../example/sipay.php).

## Gateway ID

`sipay` via `PaymentClient::sipay()` or `PaymentClient::make('sipay')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`app_id`, `app_secret`, `merchant_key`, `test_mode`, `timeout`, `success_url`, `error_url`. Optional: `allow_non_secure`, `payment_completed_by` (`app` default; if `merchant`, complete is called after 3D), `api_base_url`, `app_lang`, `bill_email`, `bill_phone`, `bill_address1`, `customer_name`, `customer_surname`, `client_ip`.

`secret_key` may be used in place of `app_secret`.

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

- The amount is in minor units in the SDK: `10000` = 100.00 TL. A decimal amount is sent to Sipay. The hash uses the amount text that was sent.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`. If omitted, `TRY` is sent. `TL` is treated as `TRY`.
- The token is obtained with `POST /api/token`; subsequent requests send `Authorization: Bearer`. The token is valid for 2 hours.
- Hash v2 uses HMAC-SHA256 + `app_secret`. The output is 64-character hex.
- Sale hash order: `total|installments_number|currency_code|merchant_key|invoice_id`.
- 3D return hash order: `payment_status|total|invoice_id|order_id|currency_code`.
- Sale webhook hash order: `status|total|invoice_id|order_id|currency_code`.
- `order.id` becomes `invoice_id`. The same `invoice_id` must not be used a second time.
- If there is no card, `pay()` produces a `purchase/link` hosted payment link. If a card is present and `allow_non_secure` is on, `paySmart2D` is called. Otherwise 3D `paySmart3D` is used.
- `createThreeDForm()` calls `paySmart3D`; Sipay returns 3DS HTML. Card data is not placed in the browser form. The request goes server to server.
- `verify()` validates the 3D return or sale webhook hash. If `payment_completed_by=merchant`, `complete` is called after a successful 3D return.
- `verifyPaymentForm()` validates the callback hash, then reads `checkstatus`.
- `query()` reads `checkstatus`. `invoice_id` must be `order.id` or `referenceTransactionId`.
- `refund()` / `partialRefund()` use the `refund` endpoint. If no amount is given, the remaining amount is refunded.
- `cancel()` first reads `checkstatus`. If it is a pre-authorization, `confirmPayment` is sent with `status=2`. If it is a sale, `amount=0` is sent to the `refund` endpoint for a same-day void.
- `preAuth()` sends `transaction_type=PreAuth`. `capture()` sends `confirmPayment` with `status=1`.
- `queryInstallments()` reads `getpos`. `vftPay()` performs an installment sale with `pay()`.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR (`SipayCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | API |
|-------|-----|
| Test | `https://provisioning.sipay.com.tr/ccpayment` |
| Live | `https://app.sipay.com.tr/ccpayment` |

The server IP must be defined on the Sipay side.

When `test_mode` is on, requests go to the Sipay test environment. Public test cards are in the Sipay documentation: Visa `4508034508034509`, Mastercard `5406675406675403`, Troy `6501700139082826`. Expiry `12/30`, CVV `000`, 3DS password `000000`.

## PHP Examples

[`example/sipay.php`](../../example/sipay.php)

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
