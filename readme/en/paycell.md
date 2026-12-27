English | [Türkçe](../tr/paycell.md)

# Paycell

## Overview

Paycell is not a bank virtual POS; it is a Turkcell payment institution. SDK name is `paycell`. It is not included in the bank table.

Compatibility matrix: [compatibility matrix](compatibility.md). Usage: [`example/paycell.php`](../../example/paycell.php).

## Gateway ID

`paycell` via `PaymentClient::paycell()` or `PaymentClient::make('paycell')`.

## Infrastructure

Independent

## Requirements

PHP 8.2+, Composer, and the merchant credentials issued by the provider. See [testing](testing.md) and [security](security.md).

## Configuration

`application_name`, `application_pwd`, `secure_code`, `merchant_code`, `msisdn`, `test_mode`, `timeout`, `success_url`, `error_url`. Optional: `allow_non_secure`, `client_ip`, `reference_prefix`, `api_base_url`, `token_base_url`, `gateway_3d_url`.

`username` may be used in place of `application_name`, `password` in place of `application_pwd`, `secret_key` in place of `secure_code`, `merchant_id` in place of `merchant_code`, `phone` in place of `msisdn`. `PaymentClient::paycell()` or `make('paycell')` is used.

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
| Reversal (`reversal`) | — |
| Query (`query`) | Yes |
| Detailed query (`queryDetailed`) | — |
| BIN query (`queryBin`) | — |
| Installment query (`queryInstallments`) | — |
| Installment sale (`vftPay`) | — |
| Create customer (`createCustomer`) | Yes |
| Update customer (`updateCustomer`) | Yes |
| Tokenize (`tokenize`) | Yes |
| Update card (`updateCard`) | Yes |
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

- The amount is in minor units in the SDK and is sent to Paycell as a kuruş string: `14990`.
- Currency is provided in the request with `currency`: `TRY`, `USD`, `EUR`, `GBP`. If omitted, `TRY` is sent. `TL` and `99` are treated as `TRY`.
- `order.id` becomes a 20-digit `referenceNumber`. Hyphens and similar characters are stripped.
- `msisdn` is required. `90` or a leading `0` is stripped.
- The card is first tokenized with `getCardTokenSecure`. PAN and CVV are sent in the token request; subsequent authorization uses `cardToken`.
- `pay()` requires a card. If `allow_non_secure` is on, `provisionAll` `SALE` is called after the token. Otherwise 3D is used.
- `createThreeDForm()` obtains a token, calls `getThreeDSession`, and produces the `threeDSecure` form. `threeDSessionId` is in `verifyEnrollmentRequestId`, `cardToken` is in the `md` field. Both must be stored.
- `verify()` reads `getThreeDSessionResult`. If `mdStatus=1`, `provisionAll` is completed and confirmed with `inquireAll`. The payload must contain `cardToken`, `orderId`, and `threeDSessionId`.
- In a pre-authorization 3D session, `transactionType=PREAUTH` is sent. Capture uses `POSTAUTH`.
- Void uses `reverse`, refund uses `refundAll`, query uses `inquireAll`. Void and a refund without an amount first read the amount from the query.
- `tokenize()` calls `getCardTokenSecure`. `createCustomer()` and `updateCustomer()` are local `msisdn` records.
- The hash is two-stage: `SHA256(applicationPwd + applicationName)` Base64, then `SHA256(applicationName + transactionId + transactionDateTime + secureCode + UPPER(securityData))` Base64. Values are converted to uppercase.
- `successUrl` must be HTTPS.

## 3D Secure / Hosted Payment

`createThreeDForm()` / `verify()` are supported. 

## Callback and Webhook Verification

Verify the callback with the provider hash or signature before treating a payment as successful. Webhook signature verification and webhook acknowledgement are separate capabilities.

## Refund and Cancellation

`refund()` is supported. `partialRefund()` is supported. `cancel()` is supported. 

## Transaction Query

`query()` is supported.

## Supported Currencies

TRY, USD, EUR, GBP (`PaycellCurrency`). See [currencies](currencies.md). Shared conversion currently uses two decimal places, including for JPY.

## Error Handling

Failures throw `OmniPayment\Exceptions\GatewayException` or an operation-specific subclass. Inspect `getMessage()` and sanitized `context()`.

## Security Notes

Do not log PAN, CVV, passwords, or raw callback payloads. 3D form `fields` may contain card data because the merchant must POST them to the provider. See [security](security.md).

## Sandbox and Production

| Environment | Token / 3D | Authorization |
|-------|------------|-----------|
| Test | `https://omccstb.turkcell.com.tr/paymentmanagement/rest` | `https://tpay-test.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |
| Live | `https://epayment.turkcell.com.tr/paymentmanagement/rest` | `https://tpay.turkcell.com.tr/tpay/provision/services/restful/getCardToken` |

| Operation | Path |
|-------|-----|
| Card token | `POST /paymentmanagement/rest/getCardTokenSecure` |
| 3D session | `POST .../getThreeDSession/` |
| 3D form | `POST /paymentmanagement/rest/threeDSecure` |
| 3D result | `POST .../getThreeDSessionResult/` |
| Sale / pre-authorization / capture | `POST .../provisionAll/` |
| Query | `POST .../inquireAll/` |
| Void | `POST .../reverse/` |
| Refund | `POST .../refundAll/` |

The success code is `responseCode=0`. `transactionId` is 20 characters, `transactionDateTime` is 17 characters (`YmdHis` + milliseconds).

When `test_mode` is on, requests go to the Paycell test environment. Published test values: `PAYCELLTEST` / `PaycellTestPassword` / `PAYCELL12345` / merchant `9998`. Sample test card `5578293000121055`, expiry `11/40`, CVV `238`.

## PHP Examples

[`example/paycell.php`](../../example/paycell.php)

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
