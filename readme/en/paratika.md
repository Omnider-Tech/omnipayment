English | [Türkçe](../tr/paratika.md)

# Paratika

## Overview

Paratika is not a bank virtual POS; it is a Payten payment institution. SDK name is `paratika`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/paratika.php`](../../example/paratika.php).

## Gateway ID

`paratika` via `PaymentClient::paratika()` or `PaymentClient::make('paratika')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`merchant`, `merchant_user`, `merchant_password`, `test_mode`, `timeout`, `success_url`, `error_url`. Optional: `secret_key`, `allow_non_secure`, `payment_model`, `customer`, `customer_email`, `client_ip`, `api_base_url`.

`merchant_id` may be used in place of `merchant`, `username` in place of `merchant_user`, `password` in place of `merchant_password`. `PaymentClient::paratika()` or `make('paratika')` is used.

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
| Webhook acknowledgement (`webhookAcknowledgement`) | — |

See the full [compatibility matrix](compatibility.md).

## Payment Flow

- The amount is in minor units in the SDK: `14990` = 149.90 TL. A decimal amount is sent to Paratika.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`, `JPY`. If omitted, `TRY` is sent. `TL` is treated as `TRY`.
- `order.id` becomes `MERCHANTPAYMENTID`.
- `RETURNURL` must be HTTPS.
- If there is no card, `pay()` produces a 3D Host hosted payment page. If a card is present and `allow_non_secure` is on, API `SALE` is called. Otherwise 3D is used.
- The default 3D model is classic 3D: the card goes to the `auth3d` address. If `payment_model=3dpay`, the card goes to the `sale3d` address.
- `createPaymentForm()` obtains `SESSIONTOKEN` and opens the `/payment/{token}` page. The card is collected on the Paratika page.
- `createThreeDForm()` first obtains `SESSIONTOKEN`, then sends the card form to the `auth3d` or `sale3d` address. `sessionToken` must be stored.
- `verify()` validates the callback `sdSha512` value. The hash is `merchantPaymentId|customerId|sessionToken|responseCode|random|secretKey` SHA-512 hex. If `secret_key` is missing, the hash is skipped.
- On classic 3D return, if `auth3DToken` is present, `SALE` or `PREAUTH` is completed with `AUTH3DTOKEN`, then `QUERYTRANSACTION` is read.
- On 3D Pay return, payment is completed on `sale3d`; `verify()` confirms with a query.
- `verifyPaymentForm()` uses the same hash and query flow.
- A Non3D sale requires `allow_non_secure`. Card expiry is sent as `mm.yyyy`.
- Void uses `VOID`, refund uses `REFUND`, query uses `QUERYTRANSACTION`, pre-authorization uses `PREAUTH`, capture uses `POSTAUTH`.
- `queryInstallments()` reads `QUERYINSTALLMENT`. BIN is the first 8 digits of the card.
- `queryBin()` reads `QUERYBIN`.
- `queryDetailed()` reads the `QUERYTRANSACTION` list. `transactionStatus=AP` is approval, `VD` is void. `PREAUTH` is pre-authorization.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. `createPaymentForm()` / `verifyPaymentForm()` are supported.

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported. `queryDetailed()` is also supported.

## Supported Currencies

TRY, USD, EUR, GBP, JPY (`ParatikaCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | API | Hosted payment |
|-------|-----|-------------|
| Test | `https://entegrasyon.paratika.com.tr/paratika/api/v2` | `https://entegrasyon.paratika.com.tr/payment/{token}` |
| Live | `https://vpos.paratika.com.tr/paratika/api/v2` | `https://vpos.paratika.com.tr/payment/{token}` |

| Operation | Path |
|-------|-----|
| Session | `POST /paratika/api/v2` `ACTION=SESSIONTOKEN` |
| 3D Pay | `POST /paratika/api/v2/post/sale3d/{token}` |
| Classic 3D | `POST /paratika/api/v2/post/auth3d/{token}` |
| Non3D sale | `POST /paratika/api/v2` `ACTION=SALE` |
| Pre-authorization | `POST /paratika/api/v2` `ACTION=PREAUTH` |
| Capture | `POST /paratika/api/v2` `ACTION=POSTAUTH` |
| Void | `POST /paratika/api/v2` `ACTION=VOID` |
| Refund | `POST /paratika/api/v2` `ACTION=REFUND` |
| Query | `POST /paratika/api/v2` `ACTION=QUERYTRANSACTION` |
| BIN | `POST /paratika/api/v2` `ACTION=QUERYBIN` |
| Installment | `POST /paratika/api/v2` `ACTION=QUERYINSTALLMENT` |

The success code is `responseCode=00`.

When `test_mode` is on, requests go to the Paratika integration environment. Test merchant credentials are obtained from Paratika. Sample test card `4546711234567894`, expiry `12/2026`, CVV `000`.

## PHP Examples

[`example/paratika.php`](../../example/paratika.php)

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
