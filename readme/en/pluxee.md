English | [Türkçe](../tr/pluxee.md)

# Pluxee

## Overview

Pluxee (formerly Sodexo) is meal-card collection. SDK name is `pluxee`. A card number is not requested. The customer pays with the GSM registered in the Pluxee mobile app and a mobile payment code.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/pluxee.php`](../../example/pluxee.php).

## Gateway ID

`pluxee` via `PaymentClient::pluxee()` or `PaymentClient::make('pluxee')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`username`, `password`, `merchant_no`, `terminal_no`, `payment_key`, `test_mode`, `timeout` (default `30`). Optional: `payment_exponent` (default `AQAB`), `hmac_key`, `login_url`, `payment_url`.

`user_name`, `merchant_code`, and `terminal_code` are other names of the same fields.

## Authentication

Authentication uses the provider fields listed in Configuration. When the current gateway implementation follows that rule, secrets are not placed on hosted forms.

## Supported Operations

| Operation | Supported |
| --- | --- |
| Sale (`pay`) | Yes |
| 3D Secure form (`createThreeDForm`) | — |
| 3D Secure verify (`verify`) | — |
| Hosted payment form (`createPaymentForm`) | — |
| Hosted payment verify (`verifyPaymentForm`) | — |
| Pre-auth (`preAuth`) | — |
| Capture (`capture`) | — |
| Cancel (`cancel`) | — |
| Refund (`refund`) | Yes |
| Partial refund (`partialRefund`) | Yes |
| Reversal (`reversal`) | Yes |
| Query (`query`) | — |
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

- The amount is in minor units in the SDK: `2500` = 25.00 TL. A decimal TL amount is sent to Pluxee.
- Currency is `TRY` only.
- `pay()` takes GSM with `phone` or `customerNumber`, and OTP with `otpCode` or `paymentCode`.
- GSM is 10 digits and starts with `5`. `0555…` and `90 555…` are normalized.
- OTP is generated in the Pluxee mobile app. The SDK does not send OTP.
- OTP is RSA-OAEP encrypted with the Pluxee `payment_key`.
- `order.id` becomes `ExternalRrn`. If absent, `transactionId` is used.
- If the Login/action token returns `5` or `6`, or the payment token returns `33` or `34`, the token is renewed.
- If `MakePayment` does not respond, a technical reversal is attempted with the same `ExternalRrn`.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `reversal()` is supported.

## Provider-Specific Operations

- `refund()` and `partialRefund()` call `MakeRefund`. `referenceTransactionId` must be the Pluxee `Rrn` returned after the sale. Amount is required. A partial refund can be made.
- `reversal()` sends `TxnStatus=R`. The last sale context in the same process is required; `referenceTransactionId` is that sale’s `ExternalRrn` value.
- Void (`TxnStatus=V`) is not used.
- The v5.3 documentation has no transaction query.

## Supported Currencies

TRY. See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Service | Test | Live |
|--------|------|-------|
| LoginWS | `https://payment.partners.uat.pluxee.com.tr/LoginWS.svc` | `https://payment.partners.pluxee.com.tr/LoginWS.svc` |
| PaymentWS | `https://payment.partners.uat.pluxee.com.tr/PaymentWS.svc` | `https://payment.partners.pluxee.com.tr/PaymentWS.svc` |

The services are IP-restricted. For integration, the server IP must be submitted to Pluxee.

When the gateway implements the switch, `test_mode` selects the provider test endpoints.

## PHP Examples

[`example/pluxee.php`](../../example/pluxee.php)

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
